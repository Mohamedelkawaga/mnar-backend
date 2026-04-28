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

    $allowedRoles = ['MANAGER', 'GM'];
    if (!in_array($role, $allowedRoles, true)) {
        json_fail('Not authorized', 403);
    }

    $data = read_json_body();

    $instr_m_id = (int)input_param($data, 'instr_m_id', 0);
    $lang = strtolower(strv(input_param($data, 'lang', 'en')));
    if ($lang !== 'ar' && $lang !== 'en') {
        $lang = 'en';
    }

    if ($instr_m_id <= 0) {
        json_fail('instr_m_id is required', 400);
    }

    // ------------------------------------------------------------
    // Main instruction
    // ------------------------------------------------------------
    $sql = "
        SELECT
            im.instr_m_id,
            im.hotel_id,
            im.created_by,
            im.content,
            im.allow_comments,
            im.is_archived,
            im.created_at,

            h.hotel_name,

            u.full_name AS created_by_name,
            p.position_id AS created_by_position_id,
            p.position_name AS created_by_position,
            d.dep_name AS created_by_department

        FROM instructions_managers im
        LEFT JOIN hotels h
               ON h.hotel_id = im.hotel_id

        JOIN users u
            ON u.user_id = im.created_by

        LEFT JOIN users_departments ud
               ON ud.user_id = u.user_id
              AND ud.hotel_id = im.hotel_id
              AND ud.is_primary = 1
        LEFT JOIN departments d
               ON d.dep_id = ud.dep_id
        LEFT JOIN positions p
               ON p.position_id = ud.position_id

        WHERE im.hotel_id = :hotel_id
          AND im.instr_m_id = :instr_m_id
          AND im.is_archived = 0
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':instr_m_id' => $instr_m_id,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_fail('Instruction not found', 404);
    }

    $request = [
        'instr_m_id' => (int)($row['instr_m_id'] ?? 0),
        'hotel_id' => (int)($row['hotel_id'] ?? 0),
        'created_by' => (int)($row['created_by'] ?? 0),
        'content' => strv($row['content'] ?? ''),
        'allow_comments' => (int)($row['allow_comments'] ?? 0),
        'is_archived' => (int)($row['is_archived'] ?? 0),
        'created_at' => strv($row['created_at'] ?? ''),
        'hotel_name' => strv($row['hotel_name'] ?? ''),

        'created_by_name' => strv($row['created_by_name'] ?? ''),
        'created_by_position_id' => (int)($row['created_by_position_id'] ?? 0),
        'created_by_position' => strv($row['created_by_position'] ?? ''),
        'created_by_department' => strv($row['created_by_department'] ?? ''),
    ];

    // ------------------------------------------------------------
    // All active MANAGER / GM users in this hotel + AGREED ack state
    // ------------------------------------------------------------
  $sqlUsers = "
    SELECT
        u.user_id,
        u.full_name,
        UPPER(TRIM(u.role)) AS role,
        IFNULL(p.position_id, 0) AS position_id,
        IFNULL(p.position_name, '') AS position_name,
        IFNULL(d.dep_name, '') AS dep_name,
        a.ack_type,
        a.ack_at

    FROM users u
    LEFT JOIN users_departments ud
        ON ud.user_id = u.user_id
       AND ud.hotel_id = u.hotel_id
       AND ud.is_primary = 1
    LEFT JOIN positions p
        ON p.position_id = ud.position_id
    LEFT JOIN departments d
        ON d.dep_id = ud.dep_id

    LEFT JOIN acknowledgements a
        ON a.user_id = u.user_id
       AND a.entity_id = :instr_m_id
       AND a.entity_type = 'MANAGER_INSTRUCTION'
       AND a.ack_type = 'AGREED'

    WHERE u.hotel_id = :hotel_id
      AND u.is_active = 1
      AND UPPER(TRIM(u.role)) IN ('MANAGER', 'GM')

    ORDER BY p.position_id ASC, u.full_name ASC
";

    $stmtUsers = $pdo->prepare($sqlUsers);
    $stmtUsers->execute([
        ':instr_m_id' => $instr_m_id,
        ':hotel_id' => $hotel_id,
    ]);

    $users = [];
    while ($u = $stmtUsers->fetch(PDO::FETCH_ASSOC)) {
        $ackType = strv($u['ack_type'] ?? '');
        $ackAt = $u['ack_at'] !== null ? strv($u['ack_at']) : '';

       $users = [];
while ($u = $stmtUsers->fetch(PDO::FETCH_ASSOC)) {
    $ackType = strv($u['ack_type'] ?? '');
    $ackAt = $u['ack_at'] !== null ? strv($u['ack_at']) : '';

    $users[] = [
        'user_id' => (int)($u['user_id'] ?? 0),
        'full_name' => strv($u['full_name'] ?? ''),
        'role' => strv($u['role'] ?? ''),
        'position_id' => (int)($u['position_id'] ?? 0),
        'position_name' => strv($u['position_name'] ?? ''),
        'dep_name' => strv($u['dep_name'] ?? ''),
        'ack_status' => ($ackType === 'AGREED') ? 'AGREED' : 'NO',
        'ack_at' => $ackAt,
    ];
}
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

        WHERE UPPER(TRIM(c.entity_type)) = 'MANAGER_INSTRUCTION'
          AND c.entity_id = :instr_m_id
          AND c.hotel_id = :hotel_id
          AND c.is_deleted = 0

        ORDER BY c.created_at ASC, c.comment_id ASC
    ";

    $stmtEvents = $pdo->prepare($sqlEvents);
    $stmtEvents->execute([
        ':instr_m_id' => $instr_m_id,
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
    error_log('get_manager_instruction_print_data error: ' . $e->getMessage());
    json_fail('Server error');
}