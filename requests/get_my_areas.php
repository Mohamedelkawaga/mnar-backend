<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv(mixed $v): string {
    return trim((string)($v ?? ''));
}



/**
 * Read request input from JSON body, POST, or GET.
 * This keeps backward compatibility with older clients that still use query params.
 */
function request_input(): array {
    $data = [];

    // JSON body (preferred for postJson clients)
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $data = $json;
        }
    }

    // Merge POST then GET (do not override explicit JSON values)
    if (!empty($_POST)) {
        foreach ($_POST as $k => $v) {
            if (!array_key_exists($k, $data)) {
                $data[$k] = $v;
            }
        }
    }
    if (!empty($_GET)) {
        foreach ($_GET as $k => $v) {
            if (!array_key_exists($k, $data)) {
                $data[$k] = $v;
            }
        }
    }

    return $data;
}
try {
    // Token-only: hotel_id and user_id come from auth context.
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized');
    }

    
    $in = request_input();
// lang: ar|en (default en)
    $lang = strtolower(strv($in['lang'] ?? 'en'));
    if ($lang !== 'ar') {
        $lang = 'en';
    }

    // Status filter:
    // Business rule for this endpoint: return ONLY pending + late.
    // UI may pass status=PENDING or status=OPEN -> treat as (PENDING,LATE).
    // status=LATE -> only late.
    $status_in = strtoupper(strv($in['status'] ?? ''));
    if ($status_in === 'OPEN') {
        $status_in = 'PENDING';
    }

    $status_list = ['PENDING', 'LATE'];
    if ($status_in !== '') {
        if ($status_in === 'PENDING') {
            $status_list = ['PENDING', 'LATE'];
        } elseif ($status_in === 'LATE') {
            $status_list = ['LATE'];
        } else {
            // Explicitly disallow DONE/CANCELED here to match the required UX.
            json_fail('Invalid status');
        }
    }

    $sql = "
        SELECT
            gr.req_id,
            gr.room_id,
            gr.dep_id,
            gr.request_type,
            gr.status,
            gr.created_at,
            gr.sla_minutes,
            gr.details,
            gr.reason_id,
            gr.finished_at,

            u.full_name AS created_by_name,

            p.position_name AS created_by_position,
            d.dep_name AS created_by_department,

            r.room_no,
            IFNULL(rt.type_name,'') AS type_name,
            ra.area_name AS room_area,

            rs.reason_group,
            rs.reason_name_en,
            rs.reason_name_ar,
            rs.default_department_id,

            IFNULL(c.comments_count, 0) AS comments_count,
            IFNULL(att.attachments_count, 0) AS attachments_count,
            IFNULL(att.attachments_count, 0) AS images_count,

            IFNULL(ta.assignments_count, 0) AS assignments_count,
            IFNULL(ack.acknowledgements_count, 0) AS acknowledgements_count

        FROM guest_requests gr
        LEFT JOIN users u ON u.user_id = gr.created_by

        LEFT JOIN users_departments ud
            ON ud.user_id = u.user_id
            AND ud.hotel_id = :hotel_id
            AND ud.is_primary = 1
        LEFT JOIN departments d ON d.dep_id = ud.dep_id
        LEFT JOIN positions p ON p.position_id = ud.position_id

        LEFT JOIN rooms r ON r.room_id = gr.room_id
        LEFT JOIN room_types rt ON rt.type_id = r.type_id
        LEFT JOIN room_areas ra
            ON ra.area_id = r.area_id
            AND (ra.hotel_id IS NULL OR ra.hotel_id = :hotel_id)

        LEFT JOIN reasons rs ON rs.reason_id = gr.reason_id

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
            WHERE entity_type = 'GUEST_REQUEST' AND hotel_id = :hotel_id
            GROUP BY entity_id
        ) ta ON ta.entity_id = gr.req_id

        LEFT JOIN (
            SELECT entity_id, COUNT(*) AS acknowledgements_count
            FROM acknowledgements
            WHERE entity_type = 'GUEST_REQUEST' AND ack_type = 'AGREED'
            GROUP BY entity_id
        ) ack ON ack.entity_id = gr.req_id

        WHERE
            gr.hotel_id = :hotel_id
            AND gr.status IN (__STATUS_IN__)
            AND EXISTS (
                SELECT 1
                FROM assignments tsa
                WHERE
                    tsa.hotel_id = :hotel_id
                    AND tsa.entity_type = 'DISTRIBUTING_SHIFT'
                    AND tsa.completed_at IS NULL
                    AND tsa.assigned_to = :user_id
                    AND tsa.entity_id = r.area_id
            )
    ";

    $params = [
        ':hotel_id' => $hotel_id,
        ':user_id'  => $user_id,
    ];

    // Bind status list safely
    $statusPlaceholders = [];
    foreach ($status_list as $i => $st) {
        $ph = ':st' . $i;
        $statusPlaceholders[] = $ph;
        $params[$ph] = $st;
    }
    $sql = str_replace('__STATUS_IN__', implode(',', $statusPlaceholders), $sql);

    $sql .= " ORDER BY gr.created_at DESC ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // =========================
    // Load assignments_list (assignments) for each request
    // entity_type = 'GUEST_REQUEST'
    // =========================
    if (!empty($rows)) {
        $reqIds = array_values(array_unique(array_map(function($r){
            return (int)($r['req_id'] ?? 0);
        }, $rows)));

        // remove zeros
        $reqIds = array_values(array_filter($reqIds, fn($v) => $v > 0));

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

            // params: hotel_id for TO, hotel_id for BY, hotel_id for assignments filter, then req ids
            $paramsA = array_merge([$hotel_id, $hotel_id, $hotel_id], $reqIds);

            $stmtA = $pdo->prepare($sqlAssign);
            $stmtA->execute($paramsA);
            $aRows = $stmtA->fetchAll(PDO::FETCH_ASSOC);

            // group by req_id
            $byReq = [];
            foreach ($aRows as $a) {
                $rid = (int)($a['entity_id'] ?? 0);
                if ($rid <= 0) continue;
                if (!isset($byReq[$rid])) { $byReq[$rid] = []; }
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

            // Attach assignments_list + copy latest assignment fields to root (optional, matches get_open_requests shape)
            foreach ($rows as &$rowA) {
                $rid = (int)($rowA['req_id'] ?? 0);
                $list = $byReq[$rid] ?? [];

                $rowA['assignments_list'] = $list;

                if (!empty($list)) {
                    $latest = $list[0];
                    $rowA['assignment_id'] = $latest['assignment_id'];
                    $rowA['assignment_type'] = $latest['assignment_type'];
                    $rowA['assigned_at'] = $latest['assigned_at'];
                    $rowA['assigned_to'] = $latest['assigned_to'];
                    $rowA['assigned_to_name'] = $latest['assigned_to_name'];
                    $rowA['assigned_to_position'] = $latest['assigned_to_position'];
                    $rowA['assigned_by'] = $latest['assigned_by'];
                    $rowA['assigned_by_name'] = $latest['assigned_by_name'];
                    $rowA['assigned_by_position'] = $latest['assigned_by_position'];
                } else {
                    $rowA['assignment_id'] = null;
                    $rowA['assignment_type'] = null;
                    $rowA['assigned_at'] = null;
                    $rowA['assigned_to'] = null;
                    $rowA['assigned_to_name'] = null;
                    $rowA['assigned_to_position'] = null;
                    $rowA['assigned_by'] = null;
                    $rowA['assigned_by_name'] = null;
                    $rowA['assigned_by_position'] = null;
                }
            }
            unset($rowA);
        } else {
            foreach ($rows as &$rowA) {
                $rowA['assignments_list'] = [];
                $rowA['assignment_id'] = null;
                $rowA['assignment_type'] = null;
                $rowA['assigned_at'] = null;
                $rowA['assigned_to'] = null;
                $rowA['assigned_to_name'] = null;
                $rowA['assigned_to_position'] = null;
                $rowA['assigned_by'] = null;
                $rowA['assigned_by_name'] = null;
                $rowA['assigned_by_position'] = null;
            }
            unset($rowA);
        }
    }


    foreach ($rows as &$row) {
        // room_area: return null when empty
        if (!isset($row['room_area']) || $row['room_area'] === '') {
            $row['room_area'] = null;
        }

        // reason_name by language
        $row['reason_name'] = null;
        if (!empty($row['reason_id'])) {
            if ($lang === 'ar') {
                $row['reason_name'] = (strv($row['reason_name_ar'] ?? '') !== '') ? $row['reason_name_ar'] : null;
            } else {
                $row['reason_name'] = (strv($row['reason_name_en'] ?? '') !== '') ? $row['reason_name_en'] : null;
            }
        }

        // UI status mapping: PENDING -> OPEN
        if (($row['status'] ?? '') === 'PENDING') {
            $row['status'] = 'OPEN';
        }

        // Ensure numeric types
        foreach (['comments_count','attachments_count','images_count','assignments_count','acknowledgements_count'] as $k) {
            $row[$k] = (int)($row[$k] ?? 0);
        }
        $row['sla_minutes'] = (int)($row['sla_minutes'] ?? 0);
    }
    unset($row);

    json_ok($rows);
} catch (Throwable $e) {
    json_fail('Failed to fetch orders');
}
