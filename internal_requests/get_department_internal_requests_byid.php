<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/counter_helper.php';

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }

    $auth_hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $auth_user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($auth_hotel_id <= 0 || $auth_user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $hotel_id = (int)($input['hotel_id'] ?? $auth_hotel_id);
    $ir_id    = (int)($input['ir_id'] ?? 0);

    if ($hotel_id <= 0 || $ir_id <= 0) {
        json_fail('Missing hotel_id or ir_id', 400);
    }

    if ($hotel_id !== $auth_hotel_id) {
        json_fail('Forbidden', 403);
    }

    $sql = "
        SELECT
            ir.ir_id,
            ir.hotel_id,
            ir.title,
            ir.details,
            ir.created_by,
            ir.created_at,

            u.full_name AS created_by_name,

            udc.position_id AS created_by_position_id,
            p.position_name AS created_by_position_name,
            dc.dep_id AS created_by_dep_id,
            dc.dep_name AS created_by_dep_name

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

        WHERE ir.hotel_id = :hotel_id
          AND ir.ir_id = :ir_id

        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':hotel_id', $hotel_id, PDO::PARAM_INT);
    $stmt->bindValue(':ir_id', $ir_id, PDO::PARAM_INT);
    $stmt->execute();

    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$row) {
        json_ok([]);
    }

    $item = [
        'ir_id' => (int)($row['ir_id'] ?? 0),
        'hotel_id' => (int)($row['hotel_id'] ?? 0),
        'title' => $row['title'] ?? '',
        'details' => $row['details'] ?? '',
        'created_by' => (int)($row['created_by'] ?? 0),
        'created_at' => $row['created_at'] ?? null,

        'created_by_name' => $row['created_by_name'] ?? '',
        'created_by_position_id' => isset($row['created_by_position_id']) ? (int)$row['created_by_position_id'] : null,
        'created_by_position_name' => $row['created_by_position_name'] ?? '',
        'created_by_dep_id' => isset($row['created_by_dep_id']) ? (int)$row['created_by_dep_id'] : null,
        'created_by_dep_name' => $row['created_by_dep_name'] ?? '',

        'comments_count' => 0,
        'ack_count' => 0,
        'attachments_count' => 0,
        'assignments_count' => 0,
        'is_acked' => 0,

        'assignment_id' => null,
        'assignment_type' => null,
        'assigned_at' => null,
        'assigned_to' => null,
        'assigned_to_name' => null,
        'assigned_to_position' => null,
        'assigned_by' => null,
        'assigned_by_name' => null,
        'assigned_by_position' => null,

        'assignments_list' => [],
        'rooms' => [],
        'departments' => [],
    ];

    $irIds = [$ir_id];

    $countersMap = counter_map($pdo, 'INTERNAL_REQUEST', $irIds, $auth_user_id);

    $sqlAssignments = "
        SELECT
            a.id AS assignment_id,
            a.entity_id AS ir_id,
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

        WHERE a.hotel_id = :hotel_id
          AND a.entity_type = 'INTERNAL_REQUEST'
          AND a.entity_id = :ir_id
        ORDER BY a.assigned_at DESC, a.id DESC
    ";

    $stmtAssignments = $pdo->prepare($sqlAssignments);
    $stmtAssignments->execute([
        ':hotel_id' => $hotel_id,
        ':ir_id' => $ir_id,
    ]);
    $assignmentRows = $stmtAssignments->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $assignmentsList = [];
    foreach ($assignmentRows as $a) {
        $assignmentsList[] = [
            'assignment_id' => isset($a['assignment_id']) ? (int)$a['assignment_id'] : null,
            'assigned_at' => $a['assigned_at'] ?? null,
            'assignment_type' => $a['assignment_type'] ?? null,
            'assigned_to' => isset($a['assigned_to']) ? (int)$a['assigned_to'] : null,
            'assigned_to_name' => $a['assigned_to_name'] ?? null,
            'assigned_to_position' => $a['assigned_to_position'] ?? null,
            'assigned_by' => isset($a['assigned_by']) ? (int)$a['assigned_by'] : null,
            'assigned_by_name' => $a['assigned_by_name'] ?? null,
            'assigned_by_position' => $a['assigned_by_position'] ?? null,
        ];
    }

    $sqlR = "
        SELECT
            irr.ir_id,
            r.room_id,
            r.room_no,
            rt.type_id,
            rt.type_name
        FROM internal_request_rooms irr
        JOIN rooms r
          ON r.room_id = irr.room_id
        LEFT JOIN room_types rt
          ON rt.type_id = r.type_id
         AND rt.hotel_id = r.hotel_id
        WHERE irr.ir_id = :ir_id
        ORDER BY irr.ir_id ASC
    ";
    $stmtR = $pdo->prepare($sqlR);
    $stmtR->execute([
        ':ir_id' => $ir_id,
    ]);

    foreach (($stmtR->fetchAll(PDO::FETCH_ASSOC) ?: []) as $rr) {
        $item['rooms'][] = [
            'room_id' => (int)$rr['room_id'],
            'room_no' => $rr['room_no'] ?? '',
            'type_id' => isset($rr['type_id']) ? (int)$rr['type_id'] : null,
            'type_name' => $rr['type_name'] ?? '',
        ];
    }

    $sqlD = "
        SELECT
            ird.ir_id,
            ird.dep_id,
            d.dep_name,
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
        WHERE ird.ir_id = :ir_id
        ORDER BY ird.ir_id ASC, ird.dep_id ASC
    ";
    $stmtD = $pdo->prepare($sqlD);
    $stmtD->execute([
        ':ir_id' => $ir_id,
    ]);

    foreach (($stmtD->fetchAll(PDO::FETCH_ASSOC) ?: []) as $dd) {
        $item['departments'][] = [
            'dep_id' => (int)$dd['dep_id'],
            'dep_name' => $dd['dep_name'] ?? '',
            'status' => $dd['status'] ?? '',
            'ack_at' => $dd['ack_at'] ?? null,
            'ack_by' => isset($dd['ack_by']) ? (int)$dd['ack_by'] : null,
            'done_at' => $dd['done_at'] ?? null,
            'done_by' => isset($dd['done_by']) ? (int)$dd['done_by'] : null,
            'cancel_at' => $dd['cancel_at'] ?? null,
            'cancel_by' => isset($dd['cancel_by']) ? (int)$dd['cancel_by'] : null,
            'created_at' => $dd['created_at'] ?? null,
        ];
    }

    $counters = $countersMap[$ir_id] ?? counter_empty_payload();

    $item['comments_count'] = (int)$counters['comments_count'];
    $item['ack_count'] = (int)$counters['ack_count'];
    $item['attachments_count'] = (int)$counters['attachments_count'];
    $item['assignments_count'] = (int)$counters['assignments_count'];
    $item['is_acked'] = (int)$counters['is_acked'];

    $item['assignments_list'] = $assignmentsList;

    if (!empty($assignmentsList)) {
        $latest = $assignmentsList[0];
        $item['assignment_id'] = $latest['assignment_id'];
        $item['assignment_type'] = $latest['assignment_type'];
        $item['assigned_at'] = $latest['assigned_at'];
        $item['assigned_to'] = $latest['assigned_to'];
        $item['assigned_to_name'] = $latest['assigned_to_name'];
        $item['assigned_to_position'] = $latest['assigned_to_position'];
        $item['assigned_by'] = $latest['assigned_by'];
        $item['assigned_by_name'] = $latest['assigned_by_name'];
        $item['assigned_by_position'] = $latest['assigned_by_position'];
    }

    json_ok($item);

} catch (Throwable $e) {
    json_fail($e->getMessage());
}