<?php
// declare(strict_types=1);

// header('Content-Type: application/json; charset=utf-8');

// require_once __DIR__ . '/../core/connect.php';
// require_once __DIR__ . '/../core/response.php';
// require_once __DIR__ . '/../core/auth_required.php';

// try {

//     $input = json_decode(file_get_contents('php://input'), true) ?: [];

//     $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
//     $auth_user_id = (int)($auth_user['user_id'] ?? 0);

//     $dep_id = (int)($input['dep_id'] ?? 0);

//     if ($hotel_id <= 0 || $dep_id <= 0 || $auth_user_id <= 0) {
//         json_ok([]);
//     }

//     // ---------------------------------------------------------------------
//     // 1) TASKS
//     // ---------------------------------------------------------------------

//     $sqlTasks = "
//         SELECT
//             t.task_id,
//             t.hotel_id,
//             t.dep_id,
//             t.reported_by,
//             t.created_by,
//             ucreator.full_name AS created_by_name,
//             t.title,
//             t.room_id,
//             r.room_no,
//             rt.type_name,
//             t.task_text,
//             t.notify_at,
//             t.created_at,
//             t.status,
//             t.done_by,
//             udone.full_name AS done_by_name,
//             t.done_at
//         FROM handover_tasks t
//         LEFT JOIN users ucreator ON ucreator.user_id = t.created_by
//         LEFT JOIN users udone ON udone.user_id = t.done_by
//         LEFT JOIN rooms r ON r.room_id = t.room_id
//         LEFT JOIN room_types rt ON rt.type_id = r.type_id
//         WHERE t.hotel_id = :hotel_id
//           AND t.dep_id = :dep_id
//           AND t.status = 'OPEN'
//         ORDER BY t.created_at DESC
//     ";

//     $stmt = $pdo->prepare($sqlTasks);
//     $stmt->execute([
//         ':hotel_id' => $hotel_id,
//         ':dep_id' => $dep_id
//     ]);

//     $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

//     if (empty($tasks)) {
//         json_ok([]);
//     }

//     $taskIds = array_values(array_unique(array_map(fn($r) => (int)$r['task_id'], $tasks)));

//     $in = implode(',', array_fill(0, count($taskIds), '?'));

//     // ---------------------------------------------------------------------
//     // 2) ASSIGNMENTS
//     // ---------------------------------------------------------------------

//     $sqlAssign = "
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
//         LEFT JOIN users uto ON uto.user_id = a.assigned_to
//         LEFT JOIN users uby ON uby.user_id = a.assigned_by

//         LEFT JOIN users_departments ud_to
//                ON ud_to.user_id = a.assigned_to
//               AND ud_to.hotel_id = ?
//               AND ud_to.dep_id = ?
//         LEFT JOIN positions pto ON pto.position_id = ud_to.position_id

//         LEFT JOIN users_departments ud_by
//                ON ud_by.user_id = a.assigned_by
//               AND ud_by.hotel_id = ?
//               AND ud_by.dep_id = ?
//         LEFT JOIN positions pby ON pby.position_id = ud_by.position_id

//         WHERE a.entity_type = 'HANDOVER'
//           AND a.entity_id IN ($in)
//         ORDER BY a.entity_id ASC, a.assigned_at DESC, a.id DESC
//     ";

//     $params = array_merge([$hotel_id,$dep_id,$hotel_id,$dep_id],$taskIds);

//     $stmtA = $pdo->prepare($sqlAssign);
//     $stmtA->execute($params);

//     $rows = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

//     $byTask = [];

//     foreach ($rows as $a) {

//         $tid = (int)$a['task_id'];

//         if (!isset($byTask[$tid])) {
//             $byTask[$tid] = [];
//         }

//         $byTask[$tid][] = [
//             'assignment_id' => (int)$a['assignment_id'],
//             'assigned_at' => $a['assigned_at'],
//             'assignment_type' => $a['assignment_type'],
//             'assigned_to' => (int)$a['assigned_to'],
//             'assigned_to_name' => $a['assigned_to_name'],
//             'assigned_to_position' => $a['assigned_to_position'],
//             'assigned_by' => (int)$a['assigned_by'],
//             'assigned_by_name' => $a['assigned_by_name'],
//             'assigned_by_position' => $a['assigned_by_position']
//         ];
//     }

//     // ---------------------------------------------------------------------
//     // 3) COMMENTS COUNT
//     // ---------------------------------------------------------------------

//     $commentsCountMap = [];

//     $sql = "
//         SELECT entity_id, COUNT(*) c
//         FROM comments
//         WHERE entity_type = 'HANDOVER'
//           AND entity_id IN ($in)
//           AND is_deleted = 0
//         GROUP BY entity_id
//     ";

//     $stmt = $pdo->prepare($sql);
//     $stmt->execute($taskIds);

//     while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
//         $commentsCountMap[(int)$r['entity_id']] = (int)$r['c'];
//     }

//     // ---------------------------------------------------------------------
//     // 4) ACK COUNT
//     // ---------------------------------------------------------------------

//     $ackCountMap = [];

//     $sql = "
//         SELECT entity_id, COUNT(*) c
//         FROM acknowledgements
//         WHERE entity_type = 'HANDOVER'
//           AND entity_id IN ($in)
//         GROUP BY entity_id
//     ";

//     $stmt = $pdo->prepare($sql);
//     $stmt->execute($taskIds);

//     while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
//         $ackCountMap[(int)$r['entity_id']] = (int)$r['c'];
//     }

//     // ---------------------------------------------------------------------
//     // 5) IS_ACKED
//     // ---------------------------------------------------------------------

//     $isAckedMap = [];

//     $sql = "
//         SELECT entity_id
//         FROM acknowledgements
//         WHERE entity_type = 'HANDOVER'
//           AND entity_id IN ($in)
//           AND user_id = ?
//     ";

//     $stmt = $pdo->prepare($sql);
//     $stmt->execute(array_merge($taskIds, [$auth_user_id]));

//     while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
//         $isAckedMap[(int)$r['entity_id']] = 1;
//     }

//     // ---------------------------------------------------------------------
//     // 6) ATTACHMENTS COUNT
//     // ---------------------------------------------------------------------

//     $attachmentsCountMap = [];

//     $sql = "
//         SELECT entity_id, COUNT(*) c
//         FROM attachments
//         WHERE entity_type = 'HANDOVER'
//           AND entity_id IN ($in)
//           AND is_deleted = 0
//         GROUP BY entity_id
//     ";

//     $stmt = $pdo->prepare($sql);
//     $stmt->execute($taskIds);

//     while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
//         $attachmentsCountMap[(int)$r['entity_id']] = (int)$r['c'];
//     }

//     // ---------------------------------------------------------------------
//     // BUILD RESPONSE
//     // ---------------------------------------------------------------------

//     foreach ($tasks as &$t) {

//         $tid = (int)$t['task_id'];

//         $list = $byTask[$tid] ?? [];

//         $t['assignments_list'] = $list;

//         if (!empty($list)) {

//             $latest = $list[0];

//             $t['assignment_id'] = $latest['assignment_id'];
//             $t['assignment_type'] = $latest['assignment_type'];
//             $t['assigned_at'] = $latest['assigned_at'];
//             $t['assigned_to'] = $latest['assigned_to'];
//             $t['assigned_to_name'] = $latest['assigned_to_name'];
//             $t['assigned_to_position'] = $latest['assigned_to_position'];
//             $t['assigned_by'] = $latest['assigned_by'];
//             $t['assigned_by_name'] = $latest['assigned_by_name'];
//             $t['assigned_by_position'] = $latest['assigned_by_position'];

//         } else {

//             $t['assignment_id'] = null;
//             $t['assignment_type'] = null;
//             $t['assigned_at'] = null;
//             $t['assigned_to'] = null;
//             $t['assigned_to_name'] = null;
//             $t['assigned_to_position'] = null;
//             $t['assigned_by'] = null;
//             $t['assigned_by_name'] = null;
//             $t['assigned_by_position'] = null;
//         }

//         $t['assignments_count'] = count($list);
//         $t['comments_count'] = $commentsCountMap[$tid] ?? 0;
//         $t['ack_count'] = $ackCountMap[$tid] ?? 0;
//         $t['attachments_count'] = $attachmentsCountMap[$tid] ?? 0;
//         $t['is_acked'] = $isAckedMap[$tid] ?? 0;
//     }

//     json_ok($tasks);

// } catch (Throwable $e) {

//     json_fail($e->getMessage());
// }


declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

try {

    $input = json_decode(file_get_contents('php://input'), true) ?: [];

    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $auth_user_id = (int)($auth_user['user_id'] ?? 0);

    $dep_id = (int)($input['dep_id'] ?? 0);

    if ($hotel_id <= 0 || $dep_id <= 0 || $auth_user_id <= 0) {
        json_ok([]);
    }

    // ---------------------------------------------------------------------
    // 1) TASKS
    // ---------------------------------------------------------------------

    $sqlTasks = "
        SELECT
            t.task_id,
            t.hotel_id,
            t.dep_id,
            t.reported_by,
            t.created_by,
            ucreator.full_name AS created_by_name,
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
            udone.full_name AS done_by_name,
            t.done_at
        FROM handover_tasks t
        LEFT JOIN users ucreator
               ON ucreator.user_id = t.created_by

        LEFT JOIN users_departments ud_creator
               ON ud_creator.user_id = t.created_by
              AND ud_creator.hotel_id = :hotel_id
              AND ud_creator.is_primary = 1

        LEFT JOIN positions pcreator
               ON pcreator.position_id = ud_creator.position_id

        LEFT JOIN users udone
               ON udone.user_id = t.done_by

        LEFT JOIN rooms r
               ON r.room_id = t.room_id

        LEFT JOIN room_types rt
               ON rt.type_id = r.type_id

        WHERE t.hotel_id = :hotel_id
          AND t.dep_id = :dep_id
          AND t.status = 'OPEN'
        ORDER BY t.created_at DESC
    ";

    $stmt = $pdo->prepare($sqlTasks);
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':dep_id' => $dep_id,
    ]);

    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (empty($tasks)) {
        json_ok([]);
    }

    $taskIds = array_values(array_unique(array_map(
        fn($r) => (int)$r['task_id'],
        $tasks
    )));

    $in = implode(',', array_fill(0, count($taskIds), '?'));

    // ---------------------------------------------------------------------
    // 2) ASSIGNMENTS
    // Unified with guest request style:
    // - user name from users
    // - position from users_departments using is_primary = 1
    // ---------------------------------------------------------------------

    $sqlAssign = "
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
        LEFT JOIN users uby
               ON uby.user_id = a.assigned_by

        LEFT JOIN users_departments ud_to
               ON ud_to.user_id = a.assigned_to
              AND ud_to.hotel_id = ?
              AND ud_to.is_primary = 1
        LEFT JOIN positions pto
               ON pto.position_id = ud_to.position_id

        LEFT JOIN users_departments ud_by
               ON ud_by.user_id = a.assigned_by
              AND ud_by.hotel_id = ?
              AND ud_by.is_primary = 1
        LEFT JOIN positions pby
               ON pby.position_id = ud_by.position_id

        WHERE a.entity_type = 'HANDOVER'
          AND a.entity_id IN ($in)
        ORDER BY a.entity_id ASC, a.assigned_at DESC, a.id DESC
    ";

    $params = array_merge([$hotel_id, $hotel_id], $taskIds);

    $stmtA = $pdo->prepare($sqlAssign);
    $stmtA->execute($params);

    $rows = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $byTask = [];

    foreach ($rows as $a) {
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

    // ---------------------------------------------------------------------
    // 3) COMMENTS COUNT
    // ---------------------------------------------------------------------

    $commentsCountMap = [];

    $sql = "
        SELECT entity_id, COUNT(*) c
        FROM comments
        WHERE entity_type = 'HANDOVER'
          AND entity_id IN ($in)
          AND is_deleted = 0
        GROUP BY entity_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($taskIds);

    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $commentsCountMap[(int)$r['entity_id']] = (int)$r['c'];
    }

    // ---------------------------------------------------------------------
    // 4) ACK COUNT
    // ---------------------------------------------------------------------

    $ackCountMap = [];

    $sql = "
        SELECT entity_id, COUNT(*) c
        FROM acknowledgements
        WHERE entity_type = 'HANDOVER'
          AND entity_id IN ($in)
        GROUP BY entity_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($taskIds);

    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $ackCountMap[(int)$r['entity_id']] = (int)$r['c'];
    }

    // ---------------------------------------------------------------------
    // 5) ACKED BY ME / IS_ACKED
    // ---------------------------------------------------------------------

    $isAckedMap = [];

    $sql = "
        SELECT entity_id
        FROM acknowledgements
        WHERE entity_type = 'HANDOVER'
          AND entity_id IN ($in)
          AND user_id = ?
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($taskIds, [$auth_user_id]));

    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $isAckedMap[(int)$r['entity_id']] = 1;
    }

    // ---------------------------------------------------------------------
    // 6) ATTACHMENTS COUNT
    // ---------------------------------------------------------------------

    $attachmentsCountMap = [];

    $sql = "
        SELECT entity_id, COUNT(*) c
        FROM attachments
        WHERE entity_type = 'HANDOVER'
          AND entity_id IN ($in)
          AND is_deleted = 0
        GROUP BY entity_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($taskIds);

    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $attachmentsCountMap[(int)$r['entity_id']] = (int)$r['c'];
    }

    // ---------------------------------------------------------------------
    // BUILD RESPONSE
    // ---------------------------------------------------------------------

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

            // Useful for UI (ack icon)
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

        $t['assignments_count'] = count($list);
        $t['comments_count'] = $commentsCountMap[$tid] ?? 0;
        $t['ack_count'] = $ackCountMap[$tid] ?? 0;
        $t['attachments_count'] = $attachmentsCountMap[$tid] ?? 0;

        // Keep both keys for compatibility / easier Flutter migration
        $t['is_acked'] = $isAckedMap[$tid] ?? 0;
        $t['acked_by_me'] = $isAckedMap[$tid] ?? 0;
    }
    unset($t);

    json_ok($tasks);

} catch (Throwable $e) {
    json_fail($e->getMessage());
}