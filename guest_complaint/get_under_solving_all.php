<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/counter_helper.php';

ini_set('display_errors', '0');

function strv($v): string {
    return trim((string)($v ?? ''));
}

function intv($v): int {
    return (int)($v ?? 0);
}

function read_json_body(): array {
    static $data = null;

    if ($data !== null) {
        return $data;
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        $data = [];
        return $data;
    }

    $decoded = json_decode($raw, true);
    $data = is_array($decoded) ? $decoded : [];
    return $data;
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $payload = read_json_body();

    $lang = strtolower(strv(
        $payload['lang'] ?? $_GET['lang'] ?? $_POST['lang'] ?? 'en'
    ));
    if (!in_array($lang, ['en', 'ar'], true)) {
        json_fail('Invalid lang (allowed: en, ar)', 400);
    }

    $limit  = intv($payload['limit'] ?? $_GET['limit'] ?? $_POST['limit'] ?? 50);
    $offset = intv($payload['offset'] ?? $_GET['offset'] ?? $_POST['offset'] ?? 0);

    if ($limit <= 0) $limit = 50;
    if ($limit > 500) $limit = 500;
    if ($offset < 0) $offset = 0;

    $sql = "
        SELECT
            gc.complaint_id,
            gc.hotel_id,
            gc.created_at,
            gc.room_id,
            r.room_no,
            rt.type_name,
            gc.details,
            gc.state,

            gc.created_by,
            u_created.full_name AS created_by_full_name,
            p_created.position_name AS created_by_position_name,
            d_created.dep_name AS created_by_department_name,

            gc.reviewer,
            u_reviewer.full_name AS reviewer_full_name,
            p_reviewer.position_name AS reviewer_position_name,
            d_reviewer.dep_name AS reviewer_department_name,

            gc.finish_by,
            u_finish.full_name AS finish_by_full_name,
            p_finish.position_name AS finish_by_position_name,
            d_finish.dep_name AS finish_by_department_name,

            gc.dep_id,
            d_task.dep_name,
            gc.helper_comment,
            gc.reviewed_at,
            gc.finish_at,
            gc.finish_details

        FROM guest_complaint gc
        LEFT JOIN rooms r
            ON r.room_id = gc.room_id
        LEFT JOIN room_types rt
            ON rt.type_id = r.type_id

        LEFT JOIN departments d_task
            ON d_task.dep_id = gc.dep_id

        LEFT JOIN users u_created
            ON u_created.user_id = gc.created_by
        LEFT JOIN users_departments ud_created
               ON ud_created.user_id = gc.created_by
              AND ud_created.hotel_id = gc.hotel_id
              AND ud_created.is_primary = 1
        LEFT JOIN departments d_created
               ON d_created.dep_id = ud_created.dep_id
        LEFT JOIN positions p_created
               ON p_created.position_id = ud_created.position_id

        LEFT JOIN users u_reviewer
            ON u_reviewer.user_id = gc.reviewer
        LEFT JOIN users_departments ud_reviewer
               ON ud_reviewer.user_id = gc.reviewer
              AND ud_reviewer.hotel_id = gc.hotel_id
              AND ud_reviewer.is_primary = 1
        LEFT JOIN departments d_reviewer
               ON d_reviewer.dep_id = ud_reviewer.dep_id
        LEFT JOIN positions p_reviewer
               ON p_reviewer.position_id = ud_reviewer.position_id

        LEFT JOIN users u_finish
            ON u_finish.user_id = gc.finish_by
        LEFT JOIN users_departments ud_finish
               ON ud_finish.user_id = gc.finish_by
              AND ud_finish.hotel_id = gc.hotel_id
              AND ud_finish.is_primary = 1
        LEFT JOIN departments d_finish
               ON d_finish.dep_id = ud_finish.dep_id
        LEFT JOIN positions p_finish
               ON p_finish.position_id = ud_finish.position_id

        WHERE gc.hotel_id = :hotel_id
          AND gc.state = 'open'
          AND gc.reviewer IS NOT NULL

        ORDER BY gc.created_at DESC, gc.complaint_id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':hotel_id', $hotel_id, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (empty($rows)) {
        json_ok([
            'lang'   => $lang,
            'data'   => [],
            'items'  => [],
            'limit'  => $limit,
            'offset' => $offset,
            'count'  => 0,
        ], 'OK');
    }

    $complaintIds = array_values(array_unique(array_map(
        static fn($r) => (int)($r['complaint_id'] ?? 0),
        $rows
    )));

    $countersMap = counter_map($pdo, 'GUEST_COMPLAINT', $complaintIds, $user_id);

    $in = implode(',', array_fill(0, count($complaintIds), '?'));

    $sqlAssign = "
        SELECT
            a.id AS assignment_id,
            a.entity_id AS complaint_id,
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
          AND a.entity_id IN ($in)
        ORDER BY a.entity_id ASC, a.assigned_at DESC, a.id DESC
    ";

    $stmtA = $pdo->prepare($sqlAssign);
    $stmtA->execute(array_merge([$hotel_id], $complaintIds));
    $assignmentsRows = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $assignmentsMap = [];
    foreach ($assignmentsRows as $a) {
        $complaintId = (int)($a['complaint_id'] ?? 0);
        if (!isset($assignmentsMap[$complaintId])) {
            $assignmentsMap[$complaintId] = [];
        }

        $assignmentsMap[$complaintId][] = [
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

    foreach ($rows as &$row) {
        $complaintId = (int)($row['complaint_id'] ?? 0);
        $counters = $countersMap[$complaintId] ?? counter_empty_payload();
        $list     = $assignmentsMap[$complaintId] ?? [];

        $row['comments_count'] = (int)($counters['comments_count'] ?? 0);
        $row['ack_count'] = (int)($counters['ack_count'] ?? 0);
        $row['attachments_count'] = (int)($counters['attachments_count'] ?? 0);
        $row['assignments_count'] = (int)($counters['assignments_count'] ?? 0);
        $row['is_acked'] = (int)($counters['is_acked'] ?? 0);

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
    }
    unset($row);

    json_ok([
        'lang'   => $lang,
        'data'   => $rows,
        'items'  => $rows,
        'limit'  => $limit,
        'offset' => $offset,
        'count'  => count($rows),
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}