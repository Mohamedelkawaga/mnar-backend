<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

function read_json_body(): array {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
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
    // hotel/user are taken ONLY from token
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    // Required req_id
    $req_raw = input_param('req_id');
    $req_str = strv($req_raw);
    if ($req_str === '' || !ctype_digit($req_str)) {
        json_fail('req_id is required', 400);
    }
    $req_id = (int)$req_str;

    // Optional lang
    $lang = strtolower(strv(input_param('lang') ?? 'en'));
    if ($lang !== 'ar' && $lang !== 'en') $lang = 'en';

    // -------------------------------------------------------------------------
    // 1) Load ONE guest request by id (same shape as get_my_orders.php items)
    // -------------------------------------------------------------------------
    $sql = "
        SELECT
            gr.req_id,
            gr.status,
            gr.final_status,
            gr.created_at,
            gr.sla_minutes,
            gr.details,
            gr.reason_id,
            gr.request_type,
            gr.room_id,
            gr.dep_id,
            gr.finished_at,

            u.full_name AS created_by_name,

            pos.position_name AS created_by_position,
            dep.dep_name AS created_by_department,

            r.room_no,
            IFNULL(rt.type_name, '') AS type_name,
            ra.area_name AS room_area,

            CASE
                WHEN :lang = 'ar' THEN rs.reason_name_ar
                ELSE rs.reason_name_en
            END AS reason_name,
            rs.reason_group,
            rs.default_department_id,
            dep_req.dep_name AS department_name,

            IFNULL(c.comments_count, 0) AS comments_count,
            IFNULL(att.attachments_count, 0) AS attachments_count,
            IFNULL(ta.assignments_count, 0) AS assignments_count,
            IFNULL(ack.acknowledgements_count, 0) AS acknowledgements_count,
            IFNULL(ackme.acked_by_me, 0) AS acked_by_me

        FROM guest_requests gr
        LEFT JOIN users u ON u.user_id = gr.created_by

        LEFT JOIN users_departments ud
            ON ud.user_id = gr.created_by
            AND ud.hotel_id = :hotel_id
            AND ud.is_primary = 1

        LEFT JOIN positions pos ON pos.position_id = ud.position_id
        LEFT JOIN departments dep ON dep.dep_id = ud.dep_id

        LEFT JOIN rooms r ON r.room_id = gr.room_id
        LEFT JOIN room_types rt ON rt.type_id = r.type_id
        LEFT JOIN room_areas ra ON ra.area_id = r.area_id

        LEFT JOIN reasons rs ON rs.reason_id = gr.reason_id

        -- Department shown on card must be the actual request department (guest_requests.dep_id)
        LEFT JOIN departments dep_req ON dep_req.dep_id = gr.dep_id

        LEFT JOIN (
            SELECT entity_id, COUNT(*) AS comments_count
            FROM comments
            WHERE entity_type = 'GUEST_REQUEST' AND is_deleted = 0
            GROUP BY entity_id
        ) c ON c.entity_id = gr.req_id

        LEFT JOIN (
            SELECT entity_id, COUNT(*) AS attachments_count
            FROM attachments
            WHERE entity_type = 'GUEST_REQUEST'
            GROUP BY entity_id
        ) att ON att.entity_id = gr.req_id

        LEFT JOIN (
            SELECT entity_id, COUNT(*) AS assignments_count
            FROM assignments
            WHERE entity_type = 'GUEST_REQUEST'
            GROUP BY entity_id
        ) ta ON ta.entity_id = gr.req_id

        LEFT JOIN (
            SELECT entity_id, COUNT(*) AS acknowledgements_count
            FROM acknowledgements
            WHERE entity_type = 'GUEST_REQUEST' AND ack_type = 'AGREED'
            GROUP BY entity_id
        ) ack ON ack.entity_id = gr.req_id

        LEFT JOIN (
            SELECT entity_id, 1 AS acked_by_me
            FROM acknowledgements
            WHERE entity_type = 'GUEST_REQUEST'
              AND user_id = :user_id
              AND ack_type = 'AGREED'
            GROUP BY entity_id
        ) ackme ON ackme.entity_id = gr.req_id

        WHERE
            gr.hotel_id = :hotel_id
            AND gr.req_id = :req_id

        LIMIT 1
    ";

    $params = [
        ':hotel_id' => $hotel_id,
        ':user_id'  => $user_id,
        ':lang'     => $lang,
        ':req_id'   => $req_id,
    ];

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_fail('Not found', 404);
    }

    // -------------------------------------------------------------------------
    // 2) Load ALL assignments for this request (same idea as get_my_orders.php)
    // -------------------------------------------------------------------------
    $sqlAssign = "
        SELECT
            ta.entity_id,
            ta.id AS assignment_id,
            ta.assigned_at,
            ta.assignment_type,
            ta.assigned_to,
            uto.full_name AS assigned_to_name,
            pto.position_name AS assigned_to_position,
            ta.assigned_by,
            uby.full_name AS assigned_by_name,
            pby.position_name AS assigned_by_position
        FROM assignments ta
        LEFT JOIN users uto ON uto.user_id = ta.assigned_to
        LEFT JOIN users uby ON uby.user_id = ta.assigned_by

        LEFT JOIN users_departments ud_to
               ON ud_to.user_id = ta.assigned_to
              AND ud_to.hotel_id = ?
              AND ud_to.is_primary = 1
        LEFT JOIN positions pto ON pto.position_id = ud_to.position_id

        LEFT JOIN users_departments ud_by
               ON ud_by.user_id = ta.assigned_by
              AND ud_by.hotel_id = ?
              AND ud_by.is_primary = 1
        LEFT JOIN positions pby ON pby.position_id = ud_by.position_id

        WHERE ta.entity_type = 'GUEST_REQUEST'
          AND ta.hotel_id = ?
          AND ta.entity_id = ?
        ORDER BY ta.assigned_at DESC, ta.id DESC
    ";

    $stmtA = $pdo->prepare($sqlAssign);
    $stmtA->execute([$hotel_id, $hotel_id, $hotel_id, $req_id]);
    $aRows = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $list = [];
    foreach ($aRows as $a) {
        $list[] = [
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

    $row['assignments_list'] = $list;

    if (!empty($list)) {
        $latest = $list[0];
        $row['assignment_id'] = $latest['assignment_id'];
        $row['assignment_type'] = $latest['assignment_type'];
        $row['assigned_at'] = $latest['assigned_at'];
        $row['assigned_to'] = $latest['assigned_to'];
        $row['assigned_to_name'] = $latest['assigned_to_name'];
        $row['assigned_to_position'] = $latest['assigned_to_position'];
        $row['assigned_by'] = $latest['assigned_by'];
        $row['assigned_by_name'] = $latest['assigned_by_name'];
        $row['assigned_by_position'] = $latest['assigned_by_position'];

        // Useful for UI (ack icon): is assigned to current user?
        $row['is_assigned_to_me'] = ((int)$latest['assigned_to'] === $user_id) ? 1 : 0;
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
        $row['is_assigned_to_me'] = 0;
    }

    // Backward compatibility: keep images_count key for older clients
    $row['images_count'] = (int)($row['attachments_count'] ?? 0);

    json_ok($row);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}