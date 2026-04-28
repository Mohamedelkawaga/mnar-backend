<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/counter_helper.php';

try {

    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $payload = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($payload)) {
        $payload = [];
    }

    $complaint_id = (int)($payload['complaint_id'] ?? 0);

    if ($complaint_id <= 0) {
        json_fail('Invalid complaint_id', 200);
    }

    /*
    |------------------------------------------------------------
    | Get complaint (ALL FIELDS)
    |------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            gc.*,
            r.room_no,
            rt.type_name

        FROM guest_complaint gc

        LEFT JOIN rooms r
            ON r.room_id = gc.room_id

        LEFT JOIN room_types rt
            ON rt.type_id = r.type_id

        WHERE gc.hotel_id = :hotel_id
          AND gc.complaint_id = :complaint_id

        LIMIT 1
    ");

    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':complaint_id' => $complaint_id
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_ok(null, 'Not Found');
    }

    /*
    |------------------------------------------------------------
    | Counters
    |------------------------------------------------------------
    */

    $countersMap = counter_map($pdo, 'GUEST_COMPLAINT', [$complaint_id], $user_id);
    $counters = $countersMap[$complaint_id] ?? counter_empty_payload();

    $row['comments_count']     = (int)$counters['comments_count'];
    $row['ack_count']          = (int)$counters['ack_count'];
    $row['attachments_count']  = (int)$counters['attachments_count'];
    $row['assignments_count']  = (int)$counters['assignments_count'];
    $row['is_acked']           = (int)$counters['is_acked'];

    /*
    |------------------------------------------------------------
    | Assignments
    |------------------------------------------------------------
    */

    $stmtA = $pdo->prepare("
        SELECT
            a.id AS assignment_id,
            a.assignment_type,
            a.assigned_at,
            a.assigned_to,
            uto.full_name AS assigned_to_name,
            pto.position_name AS assigned_to_position,
            a.assigned_by,
            uby.full_name AS assigned_by_name,
            pby.position_name AS assigned_by_position

        FROM assignments a

        LEFT JOIN users uto
            ON uto.user_id = a.assigned_to
           AND uto.hotel_id = a.hotel_id

        LEFT JOIN users_departments udto
            ON udto.user_id = a.assigned_to
           AND udto.hotel_id = a.hotel_id
           AND udto.is_primary = 1

        LEFT JOIN positions pto
            ON pto.position_id = udto.position_id

        LEFT JOIN users uby
            ON uby.user_id = a.assigned_by
           AND uby.hotel_id = a.hotel_id

        LEFT JOIN users_departments udby
            ON udby.user_id = a.assigned_by
           AND udby.hotel_id = a.hotel_id
           AND udby.is_primary = 1

        LEFT JOIN positions pby
            ON pby.position_id = udby.position_id

        WHERE a.hotel_id = ?
          AND a.entity_type = 'GUEST_COMPLAINT'
          AND a.entity_id = ?

        ORDER BY a.assigned_at DESC, a.id DESC
    ");

    $stmtA->execute([$hotel_id, $complaint_id]);

    $assignments = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $row['assignments_list'] = $assignments;

    if (!empty($assignments)) {

        $latest = $assignments[0];

        $row['assignment_id'] = (int)$latest['assignment_id'];
        $row['assignment_type'] = $latest['assignment_type'];
        $row['assigned_at'] = $latest['assigned_at'];
        $row['assigned_to'] = (int)$latest['assigned_to'];
        $row['assigned_to_name'] = $latest['assigned_to_name'];
        $row['assigned_to_position'] = $latest['assigned_to_position'];
        $row['assigned_by'] = (int)$latest['assigned_by'];
        $row['assigned_by_name'] = $latest['assigned_by_name'];
        $row['assigned_by_position'] = $latest['assigned_by_position'];

    } else {

        $row['assignment_id'] = null;
        $row['assignment_type'] = null;
        $row['assigned_at'] = null;
        $row['assigned_to'] = null;
        $row['assigned_to_name'] = null;
        $row['assigned_to_position'] = null;
        $row['assigned_by'] = null;
        $row['assigned_by_name'] = null;
        $row['assigned_by_position'] = null;
    }

    json_ok($row, 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}