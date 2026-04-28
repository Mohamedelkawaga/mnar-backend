<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

ini_set('display_errors', '0');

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

    $ir_id = (int)input_param('ir_id');
    $lang = strtolower(strv(input_param('lang'))) ?: 'en';
    if ($lang !== 'ar' && $lang !== 'en') {
        $lang = 'en';
    }

    if ($ir_id <= 0) {
        http_response_code(400);
        json_fail('Missing ir_id');
    }

    // ------------------------------------------------------------
    // Hotel name
    // ------------------------------------------------------------
    $stmt = $pdo->prepare("
        SELECT hotel_name
        FROM hotels
        WHERE hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$hotel_id]);
    $hotel = $stmt->fetch(PDO::FETCH_ASSOC);
    $hotel_name = (string)($hotel['hotel_name'] ?? '');

    // ------------------------------------------------------------
    // Main internal request details
    // ------------------------------------------------------------
    $stmt = $pdo->prepare("
        SELECT
            ir.ir_id,
            ir.hotel_id,
            ir.title,
            ir.details,
            ir.created_by,
            ir.created_at,

            IFNULL(u.full_name, '') AS created_by_name,
            udc.position_id AS created_by_position_id,
            IFNULL(p.position_name, '') AS created_by_position_name,
            dc.dep_id AS created_by_dep_id,
            IFNULL(dc.dep_name, '') AS created_by_dep_name

        FROM internal_requests ir
        LEFT JOIN users u
          ON u.user_id = ir.created_by
         AND u.hotel_id = ir.hotel_id
        LEFT JOIN users_departments udc
          ON udc.user_id = ir.created_by
         AND udc.hotel_id = ir.hotel_id
         AND udc.is_primary = 1
        LEFT JOIN positions p
          ON p.position_id = udc.position_id
        LEFT JOIN departments dc
          ON dc.dep_id = udc.dep_id
        WHERE ir.ir_id = :ir_id
          AND ir.hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':ir_id' => $ir_id,
        ':hotel_id' => $hotel_id,
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(404);
        json_fail('Internal request not found');
    }

    $request = [
        'hotel_name' => $hotel_name,

        'ir_id' => (int)($row['ir_id'] ?? 0),
        'hotel_id' => (int)($row['hotel_id'] ?? 0),
        'title' => (string)($row['title'] ?? ''),
        'details' => $row['details'] !== null ? (string)$row['details'] : '',
        'created_by' => (int)($row['created_by'] ?? 0),
        'created_at' => (string)($row['created_at'] ?? ''),

        'created_by_name' => (string)($row['created_by_name'] ?? ''),
        'created_by_position_id' => isset($row['created_by_position_id']) ? (int)$row['created_by_position_id'] : null,
        'created_by_position_name' => (string)($row['created_by_position_name'] ?? ''),
        'created_by_dep_id' => isset($row['created_by_dep_id']) ? (int)$row['created_by_dep_id'] : null,
        'created_by_dep_name' => (string)($row['created_by_dep_name'] ?? ''),
    ];

    // ------------------------------------------------------------
    // Rooms
    // ------------------------------------------------------------
    $stmt = $pdo->prepare("
        SELECT
            irr.room_id,
            r.room_no,
            rt.type_id,
            IFNULL(rt.type_name, '') AS type_name
        FROM internal_request_rooms irr
        JOIN rooms r
          ON r.room_id = irr.room_id
        LEFT JOIN room_types rt
          ON rt.type_id = r.type_id
         AND rt.hotel_id = r.hotel_id
        WHERE irr.ir_id = ?
        ORDER BY r.room_no ASC, irr.room_id ASC
    ");
    $stmt->execute([$ir_id]);

    $rooms = [];
    while ($rr = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $rooms[] = [
            'room_id' => (int)($rr['room_id'] ?? 0),
            'room_no' => (string)($rr['room_no'] ?? ''),
            'type_id' => isset($rr['type_id']) ? (int)$rr['type_id'] : null,
            'type_name' => (string)($rr['type_name'] ?? ''),
        ];
    }

    // ------------------------------------------------------------
    // Departments
    // ------------------------------------------------------------
    $stmt = $pdo->prepare("
        SELECT
            ird.dep_id,
            IFNULL(d.dep_name, '') AS dep_name,
            ird.status,
            ird.ack_at,
            ird.ack_by,
            ird.done_at,
            ird.done_by,
            ird.cancel_at,
            ird.cancel_by,
            ird.created_at
        FROM internal_request_departments ird
        LEFT JOIN departments d
          ON d.dep_id = ird.dep_id
        WHERE ird.ir_id = ?
        ORDER BY ird.dep_id ASC
    ");
    $stmt->execute([$ir_id]);

    $departments = [];
    while ($dd = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $departments[] = [
            'dep_id' => (int)($dd['dep_id'] ?? 0),
            'dep_name' => (string)($dd['dep_name'] ?? ''),
            'status' => (string)($dd['status'] ?? ''),
            'ack_at' => $dd['ack_at'] ?? null,
            'ack_by' => isset($dd['ack_by']) ? (int)$dd['ack_by'] : null,
            'done_at' => $dd['done_at'] ?? null,
            'done_by' => isset($dd['done_by']) ? (int)$dd['done_by'] : null,
            'cancel_at' => $dd['cancel_at'] ?? null,
            'cancel_by' => isset($dd['cancel_by']) ? (int)$dd['cancel_by'] : null,
            'created_at' => $dd['created_at'] ?? null,
        ];
    }

    // ------------------------------------------------------------
    // Events from comments
    // ------------------------------------------------------------
    $stmt = $pdo->prepare("
        SELECT
            c.comment_id,
            c.user_id,
            c.preset_key,
            c.comment_text,
            c.created_at,

            IFNULL(u.full_name, '') AS user_name,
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

        WHERE UPPER(TRIM(c.entity_type)) = 'INTERNAL_REQUEST'
          AND c.entity_id = :ir_id
          AND c.hotel_id = :hotel_id
          AND c.is_deleted = 0

        ORDER BY c.created_at ASC, c.comment_id ASC
    ");
    $stmt->execute([
        ':ir_id' => $ir_id,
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

    $request['rooms'] = $rooms;
    $request['departments'] = $departments;

    json_ok([
        'request' => $request,
        'events' => $events,
        'lang' => $lang,
    ], 'OK');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', 500, [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);
}