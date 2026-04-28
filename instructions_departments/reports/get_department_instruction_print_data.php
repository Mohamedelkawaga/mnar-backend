<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

function read_json_body(): array {
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function input_param(array $data, string $key, $default = null) {
    return $data[$key] ?? $_POST[$key] ?? $_GET[$key] ?? $default;
}

try {
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $role     = (string)($auth_user['role'] ?? '');

    if ($user_id <= 0 || $hotel_id <= 0) {
        json_fail('Not authorized', 401);
    }

    $data = read_json_body();

    $instr_d_id = (int)input_param($data, 'instr_d_id', 0);
    $lang = strtolower(strv(input_param($data, 'lang', 'en')));
    if ($lang !== 'ar' && $lang !== 'en') {
        $lang = 'en';
    }

    if ($instr_d_id <= 0) {
        json_fail('instr_d_id is required', 400);
    }

    // ------------------------------------------------------------
    // Main instruction
    // ------------------------------------------------------------
    $sql = "
        SELECT
            df.instr_d_id,
            df.hotel_id,
            df.target_dep_id,
            df.created_by,
            df.reported_by_user_id,
            df.source_manager_instruction_id,
            df.content,
            df.notes,
            df.allow_comments,
            df.is_archived,
            df.created_at,

            h.hotel_name,

            td.dep_name AS target_department_name,

            u1.full_name AS created_by_name,
            p1.position_name AS created_by_position,
            d1.dep_name AS created_by_department,

            u2.full_name AS reported_by_name,
            p2.position_name AS reported_by_position,
            d2.dep_name AS reported_by_department

        FROM instructions_for_departments df
        LEFT JOIN hotels h
               ON h.hotel_id = df.hotel_id

        LEFT JOIN departments td
               ON td.dep_id = df.target_dep_id

        JOIN users u1
            ON u1.user_id = df.created_by

        LEFT JOIN users_departments ud1
               ON ud1.user_id = u1.user_id
              AND ud1.hotel_id = df.hotel_id
              AND ud1.is_primary = 1
        LEFT JOIN departments d1
               ON d1.dep_id = ud1.dep_id
        LEFT JOIN positions p1
               ON p1.position_id = ud1.position_id

        LEFT JOIN users u2
               ON u2.user_id = df.reported_by_user_id
        LEFT JOIN users_departments ud2
               ON ud2.user_id = u2.user_id
              AND ud2.hotel_id = df.hotel_id
              AND ud2.is_primary = 1
        LEFT JOIN departments d2
               ON d2.dep_id = ud2.dep_id
        LEFT JOIN positions p2
               ON p2.position_id = ud2.position_id

        WHERE df.hotel_id = :hotel_id
          AND df.instr_d_id = :instr_d_id
          AND df.is_archived = 0
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':instr_d_id' => $instr_d_id,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_fail('Instruction not found', 404);
    }

    $target_dep_id = (int)($row['target_dep_id'] ?? 0);

    // Authorization similar to list endpoint
    if ($role === 'STAFF' || $role === 'MANAGER') {
        $chk = $pdo->prepare("
            SELECT COUNT(*)
            FROM users_departments
            WHERE user_id = :user_id
              AND hotel_id = :hotel_id
              AND (dep_id = :dep_id OR dep_id = 1)
        ");
        $chk->execute([
            ':user_id'  => $user_id,
            ':hotel_id' => $hotel_id,
            ':dep_id'   => $target_dep_id,
        ]);

        if ((int)$chk->fetchColumn() <= 0) {
            json_fail('Not authorized to view this department', 403);
        }
    } else {
        $allowed = ['GM', 'HOTEL_ADMIN'];
        if (!in_array($role, $allowed, true)) {
            json_fail('Not authorized', 403);
        }
    }

    $request = [
        'instr_d_id' => (int)($row['instr_d_id'] ?? 0),
        'hotel_id' => (int)($row['hotel_id'] ?? 0),
        'target_dep_id' => (int)($row['target_dep_id'] ?? 0),
        'target_department_name' => strv($row['target_department_name'] ?? ''),
        'created_by' => (int)($row['created_by'] ?? 0),
        'reported_by_user_id' => isset($row['reported_by_user_id']) ? (int)$row['reported_by_user_id'] : null,
        'source_manager_instruction_id' => isset($row['source_manager_instruction_id']) ? (int)$row['source_manager_instruction_id'] : null,
        'content' => strv($row['content'] ?? ''),
        'notes' => strv($row['notes'] ?? ''),
        'allow_comments' => (int)($row['allow_comments'] ?? 0),
        'is_archived' => (int)($row['is_archived'] ?? 0),
        'created_at' => strv($row['created_at'] ?? ''),
        'hotel_name' => strv($row['hotel_name'] ?? ''),

        'created_by_name' => strv($row['created_by_name'] ?? ''),
        'created_by_position' => strv($row['created_by_position'] ?? ''),
        'created_by_department' => strv($row['created_by_department'] ?? ''),

        'reported_by_name' => strv($row['reported_by_name'] ?? ''),
        'reported_by_position' => strv($row['reported_by_position'] ?? ''),
        'reported_by_department' => strv($row['reported_by_department'] ?? ''),
    ];

    // ------------------------------------------------------------
    // Department users + AGREED ack state
    // ------------------------------------------------------------
$sqlUsers = "
    SELECT
        u.user_id,
        u.full_name,
        IFNULL(p.position_id, 0) AS position_id,
        IFNULL(p.position_name, '') AS position_name,
        IFNULL(d.dep_name, '') AS dep_name,
        a.ack_type,
        a.ack_at

    FROM users_departments ud
    INNER JOIN users u
        ON u.user_id = ud.user_id
       AND u.hotel_id = ud.hotel_id
       AND u.is_active = 1

    LEFT JOIN positions p
        ON p.position_id = ud.position_id

    LEFT JOIN departments d
        ON d.dep_id = ud.dep_id

    LEFT JOIN acknowledgements a
        ON a.user_id = u.user_id
       AND a.entity_id = :instr_d_id
       AND a.entity_type = 'DEPARTMENT_INSTRUCTION'
       AND a.ack_type = 'AGREED'

    WHERE ud.hotel_id = :hotel_id
      AND ud.dep_id = :target_dep_id

    ORDER BY p.position_id ASC, u.full_name ASC
";

    $stmtUsers = $pdo->prepare($sqlUsers);
    $stmtUsers->execute([
        ':instr_d_id' => $instr_d_id,
        ':hotel_id' => $hotel_id,
        ':target_dep_id' => $target_dep_id,
    ]);

    $users = [];
    while ($u = $stmtUsers->fetch(PDO::FETCH_ASSOC)) {
        $ackType = strv($u['ack_type'] ?? '');
        $ackAt = $u['ack_at'] !== null ? strv($u['ack_at']) : '';

$users[] = [
    'user_id' => (int)($u['user_id'] ?? 0),
    'full_name' => strv($u['full_name'] ?? ''),
    'position_id' => (int)($u['position_id'] ?? 0),
    'position_name' => strv($u['position_name'] ?? ''),
    'dep_name' => strv($u['dep_name'] ?? ''),
    'ack_status' => ($ackType === 'AGREED') ? 'AGREED' : 'NO',
    'ack_at' => $ackAt,
];
    }

    // ------------------------------------------------------------
    // Events from comments
    // ------------------------------------------------------------
    $sqlEvents = "
        SELECT
            c.comment_id,
            c.user_id,
            c.preset_key,
            c.comment_text,
            c.created_at,

            u.full_name AS user_name,
            IFNULL(p.position_name, '') AS user_position,
            IFNULL(d.dep_name, '') AS user_department,

            COALESCE(
                NULLIF(TRIM(c.comment_text), ''),
                NULLIF(TRIM(c.preset_key), ''),
                '-'
            ) AS event_text

        FROM comments c

        LEFT JOIN users u
            ON u.user_id = c.user_id

        LEFT JOIN users_departments ud
            ON ud.user_id = c.user_id
           AND ud.hotel_id = c.hotel_id
           AND ud.is_primary = 1

        LEFT JOIN departments d
            ON d.dep_id = ud.dep_id

        LEFT JOIN positions p
            ON p.position_id = ud.position_id

        WHERE UPPER(TRIM(c.entity_type)) = 'DEPARTMENT_INSTRUCTION'
          AND c.entity_id = :instr_d_id
          AND c.hotel_id = :hotel_id
          AND c.is_deleted = 0

        ORDER BY c.created_at ASC, c.comment_id ASC
    ";

    $stmtEvents = $pdo->prepare($sqlEvents);
    $stmtEvents->execute([
        ':instr_d_id' => $instr_d_id,
        ':hotel_id' => $hotel_id,
    ]);

    $events = [];
    while ($e = $stmtEvents->fetch(PDO::FETCH_ASSOC)) {
        $events[] = [
            'comment_id' => (int)($e['comment_id'] ?? 0),
            'user_id' => (int)($e['user_id'] ?? 0),
            'user_name' => strv($e['user_name'] ?? ''),
            'user_position' => strv($e['user_position'] ?? ''),
            'user_department' => strv($e['user_department'] ?? ''),
            'event_text' => strv($e['event_text'] ?? ''),
            'created_at' => strv($e['created_at'] ?? ''),
        ];
    }

    json_ok([
        'request' => $request,
        'users' => $users,
        'events' => $events,
        'lang' => $lang,
    ], 'OK');

} catch (Throwable $e) {
    error_log('get_department_instruction_print_data error: ' . $e->getMessage());
    json_fail('Server error');
}