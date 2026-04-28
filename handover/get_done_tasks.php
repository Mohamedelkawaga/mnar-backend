<?php

// declare(strict_types=1);

// header('Content-Type: application/json; charset=utf-8');

// require_once __DIR__ . '/../core/auth_required.php';
// require_once __DIR__ . '/../core/connect.php';
// require_once __DIR__ . '/../core/response.php';

// function strv($v): string
// {
//     return trim((string)($v ?? ''));
// }

// try {
//     $input = json_decode((string)file_get_contents('php://input'), true) ?: [];

//     $auth_hotel_id = (int)($auth_user['hotel_id'] ?? 0);
//     $auth_user_id  = (int)($auth_user['user_id'] ?? 0);

//     if ($auth_hotel_id <= 0 || $auth_user_id <= 0) {
//         json_fail('Unauthorized', 401);
//     }

//     $hotel_id = (int)($input['hotel_id'] ?? $auth_hotel_id);
//     $dep_id   = (int)($input['dep_id'] ?? 0);

//     $day = trim((string)($input['day'] ?? ''));
//     if ($day === '') {
//         $day = date('Y-m-d');
//     }

//     if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
//         json_fail('Invalid day format. Use YYYY-MM-DD', 400);
//     }

//     $limit = (int)($input['limit'] ?? 200);
//     if ($limit <= 0) {
//         $limit = 200;
//     }
//     if ($limit > 500) {
//         $limit = 500;
//     }

//     if ($hotel_id <= 0 || $dep_id <= 0) {
//         json_fail('Missing hotel_id or dep_id', 400);
//     }

//     if ($hotel_id !== $auth_hotel_id) {
//         json_fail('Forbidden', 403);
//     }

//     $sql = "
//         SELECT
//             t.task_id,
//             t.hotel_id,
//             t.dep_id,
//             t.reported_by,
//             t.created_by,
//             u.full_name AS created_by_name,
//             t.title,
//             t.room_id,
//             r.room_no,
//             rt.type_name,
//             t.task_text,
//             t.notify_at,
//             t.created_at,
//             t.status,
//             t.done_by,
//             u2.full_name AS done_by_name,
//             t.done_at,

//             la.assignment_id,
//             la.assignment_type,
//             la.assigned_at,
//             la.assigned_to,
//             uto.full_name AS assigned_to_name,
//             pto.position_name AS assigned_to_position,
//             la.assigned_by,
//             uby.full_name AS assigned_by_name,
//             pby.position_name AS assigned_by_position

//         FROM handover_tasks t
//         LEFT JOIN users u
//             ON u.user_id = t.created_by
//            AND u.hotel_id = t.hotel_id
//         LEFT JOIN users u2
//             ON u2.user_id = t.done_by
//            AND u2.hotel_id = t.hotel_id

//         LEFT JOIN rooms r
//             ON r.room_id = t.room_id
//         LEFT JOIN room_types rt
//             ON rt.type_id = r.type_id

//         LEFT JOIN (
//             SELECT
//                 a.entity_id,
//                 MAX(a.id) AS max_id
//             FROM assignments a
//             WHERE a.entity_type = 'HANDOVER'
//             GROUP BY a.entity_id
//         ) x
//             ON x.entity_id = t.task_id

//         LEFT JOIN (
//             SELECT
//                 id AS assignment_id,
//                 entity_id,
//                 assignment_type,
//                 assigned_at,
//                 assigned_to,
//                 assigned_by
//             FROM assignments
//             WHERE entity_type = 'HANDOVER'
//         ) la
//             ON la.assignment_id = x.max_id

//         LEFT JOIN users uto
//             ON uto.user_id = la.assigned_to
//            AND uto.hotel_id = t.hotel_id
//         LEFT JOIN users_departments udto
//             ON udto.user_id = la.assigned_to
//            AND udto.hotel_id = t.hotel_id
//            AND udto.dep_id = t.dep_id
//            AND udto.is_primary = 1
//         LEFT JOIN positions pto
//             ON pto.position_id = udto.position_id

//         LEFT JOIN users uby
//             ON uby.user_id = la.assigned_by
//            AND uby.hotel_id = t.hotel_id
//         LEFT JOIN users_departments udby
//             ON udby.user_id = la.assigned_by
//            AND udby.hotel_id = t.hotel_id
//            AND udby.dep_id = t.dep_id
//            AND udby.is_primary = 1
//         LEFT JOIN positions pby
//             ON pby.position_id = udby.position_id

//         WHERE t.hotel_id = :hotel_id
//           AND t.dep_id = :dep_id
//           AND t.status = 'DONE'
//           AND DATE(t.done_at) = :day
//         ORDER BY t.done_at DESC, t.task_id DESC
//         LIMIT :limit
//     ";

//     $stmt = $pdo->prepare($sql);
//     $stmt->bindValue(':hotel_id', $hotel_id, PDO::PARAM_INT);
//     $stmt->bindValue(':dep_id', $dep_id, PDO::PARAM_INT);
//     $stmt->bindValue(':day', $day, PDO::PARAM_STR);
//     $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
//     $stmt->execute();

//     $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
//     if (empty($tasks)) {
//         json_ok([]);
//     }

//     $taskIds = array_values(array_unique(array_map(static fn($r) => (int)$r['task_id'], $tasks)));
//     $in = implode(',', array_fill(0, count($taskIds), '?'));

//     $asql = "
//         SELECT
//             a.id AS assignment_id,
//             a.entity_id AS task_id,
//             a.assignment_type,
//             a.assigned_at,
//             a.assigned_to,
//             uto.full_name AS assigned_to_name,
//             pto.position_name AS assigned_to_position,
//             a.assigned_by,
//             uby.full_name AS assigned_by_name,
//             pby.position_name AS assigned_by_position
//         FROM assignments a
//         LEFT JOIN users uto
//             ON uto.user_id = a.assigned_to
//            AND uto.hotel_id = a.hotel_id
//         LEFT JOIN users_departments udto
//             ON udto.user_id = a.assigned_to
//            AND udto.hotel_id = ?
//            AND udto.dep_id = ?
//            AND udto.is_primary = 1
//         LEFT JOIN positions pto
//             ON pto.position_id = udto.position_id

//         LEFT JOIN users uby
//             ON uby.user_id = a.assigned_by
//            AND uby.hotel_id = a.hotel_id
//         LEFT JOIN users_departments udby
//             ON udby.user_id = a.assigned_by
//            AND udby.hotel_id = ?
//            AND udby.dep_id = ?
//            AND udby.is_primary = 1
//         LEFT JOIN positions pby
//             ON pby.position_id = udby.position_id

//         WHERE a.hotel_id = ?
//           AND a.entity_type = 'HANDOVER'
//           AND a.entity_id IN ($in)
//         ORDER BY a.assigned_at DESC, a.id DESC
//     ";

//     $params = [$hotel_id, $dep_id, $hotel_id, $dep_id, $hotel_id, ...$taskIds];
//     $astmt = $pdo->prepare($asql);
//     $astmt->execute($params);
//     $assignments = $astmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

//     $byTask = [];
//     foreach ($assignments as $a) {
//         $tid = (int)$a['task_id'];
//         if (!isset($byTask[$tid])) {
//             $byTask[$tid] = [];
//         }

//         $byTask[$tid][] = [
//             'assignment_id' => isset($a['assignment_id']) ? (int)$a['assignment_id'] : null,
//             'assigned_at' => $a['assigned_at'] ?? null,
//             'assignment_type' => $a['assignment_type'] ?? null,
//             'assigned_to' => isset($a['assigned_to']) ? (int)$a['assigned_to'] : null,
//             'assigned_to_name' => $a['assigned_to_name'] ?? null,
//             'assigned_to_position' => $a['assigned_to_position'] ?? null,
//             'assigned_by' => isset($a['assigned_by']) ? (int)$a['assigned_by'] : null,
//             'assigned_by_name' => $a['assigned_by_name'] ?? null,
//             'assigned_by_position' => $a['assigned_by_position'] ?? null,
//         ];
//     }

//     $entityTypes = ['HANDOVER'];
//     $typesIn = implode(',', array_fill(0, count($entityTypes), '?'));

//     $commentsCountMap = [];
//     $csql = "
//         SELECT c.entity_id AS task_id, COUNT(*) AS ccount
//         FROM comments c
//         WHERE c.hotel_id = ?
//           AND c.entity_type IN ($typesIn)
//           AND c.entity_id IN ($in)
//           AND c.is_deleted = 0
//         GROUP BY c.entity_id
//     ";
//     $cstmt = $pdo->prepare($csql);
//     $cstmt->execute(array_merge([$hotel_id], $entityTypes, $taskIds));
//     while ($r = $cstmt->fetch(PDO::FETCH_ASSOC)) {
//         $commentsCountMap[(int)$r['task_id']] = (int)$r['ccount'];
//     }

//     $ackCountMap = [];
//     $acksql = "
//         SELECT a.entity_id AS task_id, COUNT(*) AS acount
//         FROM acknowledgements a
//         WHERE a.entity_type IN ($typesIn)
//           AND a.entity_id IN ($in)
//         GROUP BY a.entity_id
//     ";
//     $ackstmt = $pdo->prepare($acksql);
//     $ackstmt->execute(array_merge($entityTypes, $taskIds));
//     while ($r = $ackstmt->fetch(PDO::FETCH_ASSOC)) {
//         $ackCountMap[(int)$r['task_id']] = (int)$r['acount'];
//     }

//     $isAckedMap = [];
//     $isAcksql = "
//         SELECT a.entity_id AS task_id
//         FROM acknowledgements a
//         WHERE a.entity_type IN ($typesIn)
//           AND a.entity_id IN ($in)
//           AND a.user_id = ?
//         GROUP BY a.entity_id
//     ";
//     $isAckstmt = $pdo->prepare($isAcksql);
//     $isAckstmt->execute(array_merge($entityTypes, $taskIds, [$auth_user_id]));
//     while ($r = $isAckstmt->fetch(PDO::FETCH_ASSOC)) {
//         $isAckedMap[(int)$r['task_id']] = 1;
//     }

//     $attachmentsCountMap = [];
//     $atsql = "
//         SELECT at.entity_id AS task_id, COUNT(*) AS tcount
//         FROM attachments at
//         WHERE at.entity_type IN ($typesIn)
//           AND at.entity_id IN ($in)
//           AND at.is_deleted = 0
//         GROUP BY at.entity_id
//     ";
//     $atstmt = $pdo->prepare($atsql);
//     $atstmt->execute(array_merge($entityTypes, $taskIds));
//     while ($r = $atstmt->fetch(PDO::FETCH_ASSOC)) {
//         $attachmentsCountMap[(int)$r['task_id']] = (int)$r['tcount'];
//     }

//     $assignmentsCountMap = [];
//     foreach ($taskIds as $tid) {
//         $assignmentsCountMap[$tid] = isset($byTask[$tid]) ? count($byTask[$tid]) : 0;
//     }

//     foreach ($tasks as &$t) {
//         $tid = (int)$t['task_id'];

//         $t['assignments_list'] = $byTask[$tid] ?? [];
//         $t['assignment_id'] = (isset($t['assignment_id']) && $t['assignment_id'] !== '') ? (int)$t['assignment_id'] : null;

//         $t['assignments_count'] = $assignmentsCountMap[$tid] ?? 0;
//         $t['comments_count'] = $commentsCountMap[$tid] ?? 0;
//         $t['ack_count'] = $ackCountMap[$tid] ?? 0;
//         $t['attachments_count'] = $attachmentsCountMap[$tid] ?? 0;
//         $t['is_acked'] = $isAckedMap[$tid] ?? 0;
//     }
//     unset($t);

//     json_ok($tasks);

// } catch (Throwable $e) {
//     http_response_code(200);
//     json_fail($e->getMessage());
// }



declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';

function strv($v): string
{
    return trim((string)($v ?? ''));
}

try {
    $input = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $auth_hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $auth_user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($auth_hotel_id <= 0 || $auth_user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $hotel_id = (int)($input['hotel_id'] ?? $auth_hotel_id);
    $dep_id   = (int)($input['dep_id'] ?? 0);

    $day = trim((string)($input['day'] ?? ''));
    if ($day === '') {
        $day = date('Y-m-d');
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        json_fail('Invalid day format. Use YYYY-MM-DD', 400);
    }

    $limit = (int)($input['limit'] ?? 200);
    if ($limit <= 0) {
        $limit = 200;
    }
    if ($limit > 500) {
        $limit = 500;
    }

    if ($hotel_id <= 0 || $dep_id <= 0) {
        json_fail('Missing hotel_id or dep_id', 400);
    }

    if ($hotel_id !== $auth_hotel_id) {
        json_fail('Forbidden', 403);
    }

    $sql = "
        SELECT
            t.task_id,
            t.hotel_id,
            t.dep_id,
            t.reported_by,
            t.created_by,
            u.full_name AS created_by_name,
            pcreator.position_name AS created_by_position,
            t.title,
            t.room_id,
            r.room_no,
            rt.type_name,
            t.task_text,
            t.notify_at,
            t.created_at,
            t.status,
            t.done_by,
            u2.full_name AS done_by_name,
            pdone.position_name AS done_by_position,
            t.done_at,

            la.assignment_id,
            la.assignment_type,
            la.assigned_at,
            la.assigned_to,
            uto.full_name AS assigned_to_name,
            pto.position_name AS assigned_to_position,
            la.assigned_by,
            uby.full_name AS assigned_by_name,
            pby.position_name AS assigned_by_position

        FROM handover_tasks t

        LEFT JOIN users u
            ON u.user_id = t.created_by
           AND u.hotel_id = t.hotel_id
        LEFT JOIN users_departments ud_creator
            ON ud_creator.user_id = t.created_by
           AND ud_creator.hotel_id = t.hotel_id
           AND ud_creator.is_primary = 1
        LEFT JOIN positions pcreator
            ON pcreator.position_id = ud_creator.position_id

        LEFT JOIN users u2
            ON u2.user_id = t.done_by
           AND u2.hotel_id = t.hotel_id
        LEFT JOIN users_departments ud_done
            ON ud_done.user_id = t.done_by
           AND ud_done.hotel_id = t.hotel_id
           AND ud_done.is_primary = 1
        LEFT JOIN positions pdone
            ON pdone.position_id = ud_done.position_id

        LEFT JOIN rooms r
            ON r.room_id = t.room_id
        LEFT JOIN room_types rt
            ON rt.type_id = r.type_id

        LEFT JOIN (
            SELECT
                a.entity_id,
                MAX(a.id) AS max_id
            FROM assignments a
            WHERE a.entity_type = 'HANDOVER'
            GROUP BY a.entity_id
        ) x
            ON x.entity_id = t.task_id

        LEFT JOIN (
            SELECT
                id AS assignment_id,
                entity_id,
                assignment_type,
                assigned_at,
                assigned_to,
                assigned_by
            FROM assignments
            WHERE entity_type = 'HANDOVER'
        ) la
            ON la.assignment_id = x.max_id

        LEFT JOIN users uto
            ON uto.user_id = la.assigned_to
           AND uto.hotel_id = t.hotel_id
        LEFT JOIN users_departments udto
            ON udto.user_id = la.assigned_to
           AND udto.hotel_id = t.hotel_id
           AND udto.is_primary = 1
        LEFT JOIN positions pto
            ON pto.position_id = udto.position_id

        LEFT JOIN users uby
            ON uby.user_id = la.assigned_by
           AND uby.hotel_id = t.hotel_id
        LEFT JOIN users_departments udby
            ON udby.user_id = la.assigned_by
           AND udby.hotel_id = t.hotel_id
           AND udby.is_primary = 1
        LEFT JOIN positions pby
            ON pby.position_id = udby.position_id

        WHERE t.hotel_id = :hotel_id
          AND t.dep_id = :dep_id
          AND t.status = 'DONE'
          AND DATE(t.done_at) = :day
        ORDER BY t.done_at DESC, t.task_id DESC
        LIMIT :limit
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':hotel_id', $hotel_id, PDO::PARAM_INT);
    $stmt->bindValue(':dep_id', $dep_id, PDO::PARAM_INT);
    $stmt->bindValue(':day', $day, PDO::PARAM_STR);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (empty($tasks)) {
        json_ok([]);
    }

    $taskIds = array_values(array_unique(array_map(
        static fn($r) => (int)$r['task_id'],
        $tasks
    )));
    $in = implode(',', array_fill(0, count($taskIds), '?'));

    $asql = "
        SELECT
            a.id AS assignment_id,
            a.entity_id AS task_id,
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
           AND udto.hotel_id = ?
           AND udto.is_primary = 1
        LEFT JOIN positions pto
            ON pto.position_id = udto.position_id

        LEFT JOIN users uby
            ON uby.user_id = a.assigned_by
           AND uby.hotel_id = a.hotel_id
        LEFT JOIN users_departments udby
            ON udby.user_id = a.assigned_by
           AND udby.hotel_id = ?
           AND udby.is_primary = 1
        LEFT JOIN positions pby
            ON pby.position_id = udby.position_id

        WHERE a.hotel_id = ?
          AND a.entity_type = 'HANDOVER'
          AND a.entity_id IN ($in)
        ORDER BY a.entity_id ASC, a.assigned_at DESC, a.id DESC
    ";

    $params = [$hotel_id, $hotel_id, $hotel_id, ...$taskIds];
    $astmt = $pdo->prepare($asql);
    $astmt->execute($params);
    $assignments = $astmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $byTask = [];
    foreach ($assignments as $a) {
        $tid = (int)$a['task_id'];
        if (!isset($byTask[$tid])) {
            $byTask[$tid] = [];
        }

        $byTask[$tid][] = [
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

    $entityTypes = ['HANDOVER'];
    $typesIn = implode(',', array_fill(0, count($entityTypes), '?'));

    $commentsCountMap = [];
    $csql = "
        SELECT c.entity_id AS task_id, COUNT(*) AS ccount
        FROM comments c
        WHERE c.hotel_id = ?
          AND c.entity_type IN ($typesIn)
          AND c.entity_id IN ($in)
          AND c.is_deleted = 0
        GROUP BY c.entity_id
    ";
    $cstmt = $pdo->prepare($csql);
    $cstmt->execute(array_merge([$hotel_id], $entityTypes, $taskIds));
    while ($r = $cstmt->fetch(PDO::FETCH_ASSOC)) {
        $commentsCountMap[(int)$r['task_id']] = (int)$r['ccount'];
    }

    $ackCountMap = [];
    $acksql = "
        SELECT a.entity_id AS task_id, COUNT(*) AS acount
        FROM acknowledgements a
        WHERE a.entity_type IN ($typesIn)
          AND a.entity_id IN ($in)
        GROUP BY a.entity_id
    ";
    $ackstmt = $pdo->prepare($acksql);
    $ackstmt->execute(array_merge($entityTypes, $taskIds));
    while ($r = $ackstmt->fetch(PDO::FETCH_ASSOC)) {
        $ackCountMap[(int)$r['task_id']] = (int)$r['acount'];
    }

    $isAckedMap = [];
    $isAcksql = "
        SELECT a.entity_id AS task_id
        FROM acknowledgements a
        WHERE a.entity_type IN ($typesIn)
          AND a.entity_id IN ($in)
          AND a.user_id = ?
        GROUP BY a.entity_id
    ";
    $isAckstmt = $pdo->prepare($isAcksql);
    $isAckstmt->execute(array_merge($entityTypes, $taskIds, [$auth_user_id]));
    while ($r = $isAckstmt->fetch(PDO::FETCH_ASSOC)) {
        $isAckedMap[(int)$r['task_id']] = 1;
    }

    $attachmentsCountMap = [];
    $atsql = "
        SELECT at.entity_id AS task_id, COUNT(*) AS tcount
        FROM attachments at
        WHERE at.entity_type IN ($typesIn)
          AND at.entity_id IN ($in)
          AND at.is_deleted = 0
        GROUP BY at.entity_id
    ";
    $atstmt = $pdo->prepare($atsql);
    $atstmt->execute(array_merge($entityTypes, $taskIds));
    while ($r = $atstmt->fetch(PDO::FETCH_ASSOC)) {
        $attachmentsCountMap[(int)$r['task_id']] = (int)$r['tcount'];
    }

    $assignmentsCountMap = [];
    foreach ($taskIds as $tid) {
        $assignmentsCountMap[$tid] = isset($byTask[$tid]) ? count($byTask[$tid]) : 0;
    }

    foreach ($tasks as &$t) {
        $tid = (int)$t['task_id'];

        $list = $byTask[$tid] ?? [];
        $t['assignments_list'] = $list;

        if (!empty($list)) {
            $latest = $list[0];

            $t['assignment_id'] = $latest['assignment_id'];
            $t['assignment_type'] = $latest['assignment_type'];
            $t['assigned_at'] = $latest['assigned_at'];
            $t['assigned_to'] = $latest['assigned_to'];
            $t['assigned_to_name'] = $latest['assigned_to_name'];
            $t['assigned_to_position'] = $latest['assigned_to_position'];
            $t['assigned_by'] = $latest['assigned_by'];
            $t['assigned_by_name'] = $latest['assigned_by_name'];
            $t['assigned_by_position'] = $latest['assigned_by_position'];
            $t['is_assigned_to_me'] = ((int)$latest['assigned_to'] === $auth_user_id) ? 1 : 0;
        } else {
            $t['assignment_id'] = null;
            $t['assignment_type'] = null;
            $t['assigned_at'] = null;
            $t['assigned_to'] = null;
            $t['assigned_to_name'] = null;
            $t['assigned_to_position'] = null;
            $t['assigned_by'] = null;
            $t['assigned_by_name'] = null;
            $t['assigned_by_position'] = null;
            $t['is_assigned_to_me'] = 0;
        }

        $t['assignments_count'] = $assignmentsCountMap[$tid] ?? 0;
        $t['comments_count'] = $commentsCountMap[$tid] ?? 0;
        $t['ack_count'] = $ackCountMap[$tid] ?? 0;
        $t['attachments_count'] = $attachmentsCountMap[$tid] ?? 0;

        $t['is_acked'] = $isAckedMap[$tid] ?? 0;
        $t['acked_by_me'] = $isAckedMap[$tid] ?? 0;
    }
    unset($t);

    json_ok($tasks);

} catch (Throwable $e) {
    http_response_code(200);
    json_fail($e->getMessage());
}