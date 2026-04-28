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

    // Required dep_id (can come from query params, form data, or JSON body)
    $dep_raw = input_param('dep_id');
    $dep_str = strv($dep_raw);
    if ($dep_str === '' || !ctype_digit($dep_str)) {
        json_fail('dep_id is required', 400);
    }
    $dep_id = (int)$dep_str;

    // Optional
    $lang = strtolower(strv(input_param('lang') ?? 'en'));
    if ($lang !== 'ar' && $lang !== 'en') $lang = 'en';

    // status is REQUIRED (we are building multiple panels on it)
    $status_in_raw = input_param('status');
    $status_in = strtoupper(strv($status_in_raw));
    if ($status_in === '') {
        json_fail('status is required', 400);
    }

    $allowed_status = ['PENDING', 'LATE', 'DONE', 'CANCELED'];
    if (!in_array($status_in, $allowed_status, true)) {
        json_fail('Invalid status', 400);
    }

    // final_status is optional (used mainly with DONE to split IN_TIME vs LATE)
    $final_in_raw = input_param('final_status');
    $final_in = strtoupper(strv($final_in_raw));
    if ($final_in !== '') {
        $allowed_final = ['IN_TIME', 'LATE', 'CANCELED'];
        if (!in_array($final_in, $allowed_final, true)) {
            json_fail('Invalid final_status', 400);
        }
    }

    // DONE can be filtered by day (YYYY-MM-DD). Default = today.
    $day_raw = input_param('day');
    $day = strv($day_raw);
    if ($status_in === 'DONE') {
        if ($day === '') {
            $day = date('Y-m-d');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            json_fail('Invalid day format, expected YYYY-MM-DD', 400);
        }
    }

    // -------------------------------------------------------------------------
    // 1) Base guest requests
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

        LEFT JOIN departments dep_def ON dep_def.dep_id = rs.default_department_id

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
            gr.dep_id = :dep_id
            AND gr.hotel_id = :hotel_id
            {{STATUS_WHERE}}
            {{FINAL_STATUS_WHERE}}
            {{DAY_WHERE}}

        ORDER BY gr.created_at DESC
    ";

    // Build status filter
    $status_where = '';
    $final_where = '';
    $day_where = '';
    $params = [
        ':dep_id' => $dep_id,
        ':hotel_id' => $hotel_id,
        ':lang' => $lang,
        ':user_id' => $user_id,
    ];

    $status_where = "AND gr.status = :status";
    $params[':status'] = $status_in;

    if ($final_in !== '') {
        $final_where = "AND gr.final_status = :final_status";
        $params[':final_status'] = $final_in;
    }

    if ($status_in === 'DONE') {
        $day_where = "AND DATE(gr.finished_at) = :day";
        $params[':day'] = $day;
    }

    $sql = str_replace('{{STATUS_WHERE}}', $status_where, $sql);
    $sql = str_replace('{{FINAL_STATUS_WHERE}}', $final_where, $sql);
    $sql = str_replace('{{DAY_WHERE}}', $day_where, $sql);


    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // If empty -> return
    if (empty($rows)) {
        json_ok([]);
    }

    // -------------------------------------------
    // 2) Load ALL assignments for those requests 
    // -------------------------------------------
    $reqIds = array_values(array_unique(array_map(function($r){
        return (int)($r['req_id'] ?? 0);
    }, $rows)));

    $in = implode(',', array_fill(0, count($reqIds), '?'));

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
          AND ta.entity_id IN ($in)
        ORDER BY ta.entity_id ASC, ta.assigned_at DESC, ta.id DESC
    ";

    // params: hotel_id for TO, hotel_id for BY, hotel_id for assignments filter, then req ids
    $params = array_merge([$hotel_id, $hotel_id, $hotel_id], $reqIds);

    $stmtA = $pdo->prepare($sqlAssign);
    $stmtA->execute($params);
    $aRows = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Group assignments by req_id
    $byReq = [];
    foreach ($aRows as $a) {
        $rid = (int)$a['entity_id'];
        if (!isset($byReq[$rid])) $byReq[$rid] = [];
        $byReq[$rid][] = [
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

    // Attach assignments_list + copy latest assignment fields to root
    foreach ($rows as &$row) {
        $rid = (int)($row['req_id'] ?? 0);
        $list = $byReq[$rid] ?? [];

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
    }
    unset($row);

    json_ok($rows);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}