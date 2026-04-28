<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

ini_set('display_errors', '0');

/**
 * Small helpers (match project style).
 */
function strv(mixed $v): string {
    return trim((string)($v ?? ''));
}

function read_json_body(): array {
    static $cached = null;
    if ($cached !== null) return $cached;

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        $cached = [];
        return $cached;
    }

    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

function input_param(string $key) {
    if (isset($_GET[$key])) return $_GET[$key];
    if (isset($_POST[$key])) return $_POST[$key];
    $json = read_json_body();
    return $json[$key] ?? null;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        json_fail('Method not allowed');
    }

    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($user_id <= 0 || $hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    $complaint_id = (int)input_param('complaint_id');
    $lang = strtolower(strv(input_param('lang'))) ?: 'en';
    if ($lang !== 'ar' && $lang !== 'en') {
        $lang = 'en';
    }

    if ($complaint_id <= 0) {
        http_response_code(400);
        json_fail('Missing complaint_id');
    }

    /*
    |------------------------------------------------------------
    | Hotel name
    |------------------------------------------------------------
    */
    $stmt = $pdo->prepare("
        SELECT hotel_name
        FROM hotels
        WHERE hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$hotel_id]);
    $hotel = $stmt->fetch(PDO::FETCH_ASSOC);
    $hotel_name = (string)($hotel['hotel_name'] ?? '');

    /*
    |------------------------------------------------------------
    | Complaint details
    |------------------------------------------------------------
    */
    $stmt = $pdo->prepare("
        SELECT
            gc.complaint_id,
            gc.hotel_id,
            gc.created_by,
            gc.created_at,
            gc.room_id,
            gc.details,
            gc.state,
            gc.reviewer,
            gc.reviewed_at,
            gc.helper_comment,
            gc.dep_id,
            gc.finish_by,
            gc.finish_at,
            gc.finish_details,

            cu.full_name AS created_by_name,
            IFNULL(cp.position_name, '') AS created_by_position,
            IFNULL(cd_creator.dep_name, '') AS created_by_department,

            IFNULL(d_to.dep_name, '') AS department_name,

            IFNULL(r.room_no, '') AS room_no,
            IFNULL(rt.type_name, '') AS room_type,

            IFNULL(ru.full_name, '') AS reviewer_name,
            IFNULL(rp.position_name, '') AS reviewer_position,

            IFNULL(fu.full_name, '') AS finish_by_name,
            IFNULL(fp.position_name, '') AS finish_by_position

        FROM guest_complaint gc

        LEFT JOIN users cu
            ON cu.user_id = gc.created_by

        LEFT JOIN users_departments cud
            ON cud.user_id = gc.created_by
           AND cud.hotel_id = gc.hotel_id
           AND cud.is_primary = 1

        LEFT JOIN positions cp
            ON cp.position_id = cud.position_id

        LEFT JOIN departments cd_creator
            ON cd_creator.dep_id = cud.dep_id

        LEFT JOIN departments d_to
            ON d_to.dep_id = gc.dep_id

        LEFT JOIN rooms r
            ON r.room_id = gc.room_id

        LEFT JOIN room_types rt
            ON rt.type_id = r.type_id

        LEFT JOIN users ru
            ON ru.user_id = gc.reviewer

        LEFT JOIN users_departments rud
            ON rud.user_id = gc.reviewer
           AND rud.hotel_id = gc.hotel_id
           AND rud.is_primary = 1

        LEFT JOIN positions rp
            ON rp.position_id = rud.position_id

        LEFT JOIN users fu
            ON fu.user_id = gc.finish_by

        LEFT JOIN users_departments fud
            ON fud.user_id = gc.finish_by
           AND fud.hotel_id = gc.hotel_id
           AND fud.is_primary = 1

        LEFT JOIN positions fp
            ON fp.position_id = fud.position_id

        WHERE gc.complaint_id = :complaint_id
          AND gc.hotel_id = :hotel_id
        LIMIT 1
    ");

    $stmt->execute([
        ':complaint_id' => $complaint_id,
        ':hotel_id' => $hotel_id,
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(404);
        json_fail('Complaint not found');
    }

    $complaint = [
        'hotel_name' => $hotel_name,

        'complaint_id' => (int)($row['complaint_id'] ?? 0),
        'hotel_id' => (int)($row['hotel_id'] ?? 0),
        'created_by' => (int)($row['created_by'] ?? 0),
        'created_at' => (string)($row['created_at'] ?? ''),
        'room_id' => (int)($row['room_id'] ?? 0),

        'details' => $row['details'] !== null ? (string)$row['details'] : '',
        'state' => (string)($row['state'] ?? ''),

        'reviewer' => $row['reviewer'] !== null ? (int)$row['reviewer'] : 0,
        'reviewed_at' => $row['reviewed_at'] !== null ? (string)$row['reviewed_at'] : '',

        'helper_comment' => $row['helper_comment'] !== null ? (string)$row['helper_comment'] : '',

        'dep_id' => $row['dep_id'] !== null ? (int)$row['dep_id'] : 0,
        'department_name' => (string)($row['department_name'] ?? ''),

        'finish_by' => $row['finish_by'] !== null ? (int)$row['finish_by'] : 0,
        'finish_at' => $row['finish_at'] !== null ? (string)$row['finish_at'] : '',
        'finish_details' => $row['finish_details'] !== null ? (string)$row['finish_details'] : '',

        'created_by_name' => (string)($row['created_by_name'] ?? ''),
        'created_by_position' => (string)($row['created_by_position'] ?? ''),
        'created_by_department' => (string)($row['created_by_department'] ?? ''),

        'room_no' => (string)($row['room_no'] ?? ''),
        'room_type' => (string)($row['room_type'] ?? ''),

        'reviewer_name' => (string)($row['reviewer_name'] ?? ''),
        'reviewer_position' => (string)($row['reviewer_position'] ?? ''),

        'finish_by_name' => (string)($row['finish_by_name'] ?? ''),
        'finish_by_position' => (string)($row['finish_by_position'] ?? ''),
    ];

    /*
    |------------------------------------------------------------
    | Events (comments timeline)
    |------------------------------------------------------------
    */
    $stmt = $pdo->prepare("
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

        WHERE c.entity_type = 'GUEST_COMPLAINT'
          AND c.entity_id = :complaint_id
          AND c.hotel_id = :hotel_id
          AND c.is_deleted = 0

        ORDER BY c.created_at ASC, c.comment_id ASC
    ");

    $stmt->execute([
        ':complaint_id' => $complaint_id,
        ':hotel_id' => $hotel_id,
    ]);

    $events = [];
    while ($e = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $events[] = [
            'comment_id' => (int)($e['comment_id'] ?? 0),
            'user_id' => (int)($e['user_id'] ?? 0),
            'user_name' => (string)($e['user_name'] ?? ''),
            'user_position' => (string)($e['user_position'] ?? ''),
            'user_department' => (string)($e['user_department'] ?? ''),
            'event_text' => (string)($e['event_text'] ?? ''),
            'created_at' => (string)($e['created_at'] ?? ''),
        ];
    }

    json_ok([
        'complaint' => $complaint,
        'events' => $events,
        'lang' => $lang,
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', 500, [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);
}