<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

function read_json_body(): array {
    static $cached = null;
    if ($cached !== null) return $cached;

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

function int_param(string $key): int {
    $v = strv(input_param($key));
    if ($v === '' || !ctype_digit($v)) return 0;
    return (int)$v;
}

function validate_date_ymd(string $v): bool {
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
}

try {
    // hotel/user ONLY from token
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    // lang (optional)
    $lang = strtolower(strv(input_param('lang') ?? 'en'));
    if ($lang !== 'ar' && $lang !== 'en') $lang = 'en';

    // ----------------------------
    // Filters (all optional)
    // ----------------------------
    $dep_id    = int_param('dep_id');
    $room_id   = int_param('room_id');
    $area_id   = int_param('area_id');
    $reason_id = int_param('reason_id');
    $req_id    = int_param('req_id');

    $date_from = strv(input_param('date_from')); // YYYY-MM-DD
    $date_to   = strv(input_param('date_to'));   // YYYY-MM-DD

    if ($date_from !== '' && !validate_date_ymd($date_from)) {
        json_fail('Invalid date_from format, expected YYYY-MM-DD', 400);
    }
    if ($date_to !== '' && !validate_date_ymd($date_to)) {
        json_fail('Invalid date_to format, expected YYYY-MM-DD', 400);
    }

    // status (optional)
    $status_in = strtoupper(strv(input_param('status')));
    $status_map = [
        'PENDING'   => 'PENDING',
        'LATE'      => 'LATE',
        'DONE'      => 'DONE',
        'CANCELED'  => 'CANCELED',
        'CANCELLED' => 'CANCELED',
        ''          => '',
    ];
    if (!isset($status_map[$status_in])) {
        json_fail('Invalid status', 400);
    }
    $status_db = $status_map[$status_in];

    // final_status (optional)
    $final_in = strtoupper(strv(input_param('final_status')));
    if ($final_in !== '') {
        $allowed_final = ['IN_TIME', 'LATE', 'CANCELED'];
        if (!in_array($final_in, $allowed_final, true)) {
            json_fail('Invalid final_status', 400);
        }
    }

    // Pagination
    $limit = int_param('limit');
    if ($limit <= 0) $limit = 30;
    if ($limit > 30) $limit = 30;

    $offset_raw = strv(input_param('offset'));
    $offset = 0;
    if ($offset_raw !== '') {
        if (!ctype_digit($offset_raw)) json_fail('Invalid offset', 400);
        $offset = (int)$offset_raw;
        if ($offset < 0) $offset = 0;
    }

    // Sorting
    $sort_by = strtolower(strv(input_param('sort_by') ?? 'created_at'));
    $sort_dir = strtoupper(strv(input_param('sort_dir') ?? 'DESC'));
    if ($sort_dir !== 'ASC' && $sort_dir !== 'DESC') $sort_dir = 'DESC';

    $sort_map = [
        'created_at'   => 'gr.created_at',
        'req_id'       => 'gr.req_id',
        'status'       => 'gr.status',
        'final_status' => 'gr.final_status',
        'room_no'      => 'r.room_no',
    ];
    if (!isset($sort_map[$sort_by])) $sort_by = 'created_at';
    $order_sql = $sort_map[$sort_by] . ' ' . $sort_dir;

    // ----------------------------
    // WHERE builder
    // ----------------------------
    $where = [];
    $params = [
        ':hotel_id' => $hotel_id,
        ':user_id'  => $user_id,
        ':lang'     => $lang,
    ];

    // mandatory hotel scope
    $where[] = "gr.hotel_id = :hotel_id";

    if ($dep_id > 0) {
        $where[] = "gr.dep_id = :dep_id";
        $params[':dep_id'] = $dep_id;
    }

    if ($req_id > 0) {
        $where[] = "gr.req_id = :req_id";
        $params[':req_id'] = $req_id;
    } else {
        if ($status_db !== '') {
            $where[] = "gr.status = :status";
            $params[':status'] = $status_db;
        }

        if ($final_in !== '') {
            $where[] = "gr.final_status = :final_status";
            $params[':final_status'] = $final_in;
        }

        if ($room_id > 0) {
            $where[] = "gr.room_id = :room_id";
            $params[':room_id'] = $room_id;
        }

        if ($reason_id > 0) {
            $where[] = "gr.reason_id = :reason_id";
            $params[':reason_id'] = $reason_id;
        }

        if ($area_id > 0) {
            $where[] = "r.area_id = :area_id";
            $params[':area_id'] = $area_id;
        }

        if ($date_from !== '' && $date_to !== '') {
            $where[] = "gr.created_at BETWEEN :date_from_start AND :date_to_end";
            $params[':date_from_start'] = $date_from . ' 00:00:00';
            $params[':date_to_end']     = $date_to   . ' 23:59:59';
        } elseif ($date_from !== '') {
            $where[] = "gr.created_at >= :date_from_start";
            $params[':date_from_start'] = $date_from . ' 00:00:00';
        } elseif ($date_to !== '') {
            $where[] = "gr.created_at <= :date_to_end";
            $params[':date_to_end'] = $date_to . ' 23:59:59';
        }
    }

    $where_sql = '';
    if (!empty($where)) {
        $where_sql = 'WHERE ' . implode("\n            AND ", $where);
    }

    // ----------------------------
    // Main SELECT (limit/offset)
    // ----------------------------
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

        $where_sql

        ORDER BY $order_sql
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    // Bind named params (must match tokens)
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (empty($rows)) {
        json_ok([]);
    }

    // ----------------------------
    // Load assignments_list (only for returned page reqIds)
    // ----------------------------
    $reqIds = array_values(array_unique(array_map(function($r){
        return (int)($r['req_id'] ?? 0);
    }, $rows)));

    $byReq = [];
    if (!empty($reqIds)) {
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

        $aParams = array_merge([$hotel_id, $hotel_id, $hotel_id], $reqIds);

        $stmtA = $pdo->prepare($sqlAssign);
        $stmtA->execute($aParams);
        $aRows = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($aRows as $a) {
            $rid = (int)($a['entity_id'] ?? 0);
            if ($rid <= 0) continue;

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
    }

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

            $row['is_assigned_to_me'] = ((int)($latest['assigned_to'] ?? 0) === $user_id) ? 1 : 0;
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

        // Backward compatibility: keep images_count
        $row['images_count'] = (int)($row['attachments_count'] ?? 0);
    }
    unset($row);

    // IMPORTANT: return List directly (controller expects res['data'] as List)
    json_ok($rows);

} catch (Throwable $e) {
    json_fail('Server error', 500, [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);
}