<?php

// declare(strict_types=1);

// header('Content-Type: application/json; charset=utf-8');

// require_once __DIR__ . '/../core/connect.php';
// require_once __DIR__ . '/../core/response.php';
// require_once __DIR__ . '/../core/main_gate.php';

// function to_int($v, $default = 0) { return is_numeric($v) ? (int)$v : $default; }

// function fetch_enum_values(PDO $pdo, string $table, string $column): array {
//     $stmt = $pdo->prepare("
//         SELECT COLUMN_TYPE
//         FROM information_schema.COLUMNS
//         WHERE TABLE_SCHEMA = DATABASE()
//           AND TABLE_NAME = :t
//           AND COLUMN_NAME = :c
//         LIMIT 1
//     ");
//     $stmt->execute([':t' => $table, ':c' => $column]);
//     $row = $stmt->fetch(PDO::FETCH_ASSOC);
//     if (!$row) return [];

//     $type = $row['COLUMN_TYPE'] ?? '';
//     // enum('A','B','C')
//     if (!preg_match("/^enum\\((.*)\\)$/i", $type, $m)) return [];

//     $inside = $m[1];
//     // split by ',' but keep quoted strings safe
//     preg_match_all("/'((?:\\\\'|[^'])*)'/", $inside, $mm);
//     $vals = [];
//     foreach ($mm[1] as $x) $vals[] = str_replace("\\'", "'", $x);
//     return $vals;
// }

// function pick_enum(array $values, array $candidates, string $fallback = ''): string {
//     foreach ($candidates as $c) {
//         if (in_array($c, $values, true)) return $c;
//     }
//     return $fallback;
// }

// try {
//     $user_id = to_int($_GET['user_id'] ?? 0);
//     $limit   = to_int($_GET['limit'] ?? 200);
//     if ($user_id <= 0) json_fail('user_id is required');
//     if ($limit <= 0) $limit = 200;

//     // 1) user + role + hotel_id
//     $stUser = $pdo->prepare("SELECT user_id, full_name, role, hotel_id, is_active FROM users WHERE user_id = :id LIMIT 1");
//     $stUser->execute([':id' => $user_id]);
//     $user = $stUser->fetch(PDO::FETCH_ASSOC);
//     if (!$user) json_fail('User not found');
//     if ((int)$user['is_active'] !== 1) json_fail('User is inactive');

//     $role = strtoupper((string)$user['role']);
//     $hotel_id = (int)$user['hotel_id'];

//     // 2) departments of user
//     // جدولك اسمه users_departments (مش user_departments)
//     $stDeps = $pdo->prepare("SELECT dep_id, is_primary FROM users_departments WHERE user_id = :uid AND hotel_id = :hid");
//     $stDeps->execute([':uid' => $user_id, ':hid' => $hotel_id]);
//     $depsRows = $stDeps->fetchAll(PDO::FETCH_ASSOC);
//     $depIds = array_values(array_unique(array_map(fn($r)=> (int)$r['dep_id'], $depsRows)));

//     // لو GM ومش متسجل له deps، هنسيب dep filter مفتوح
//     $isGM = ($role === 'GM');

//     // detect enums for acknowledgements/comments/attachments
//     $ackEnums = fetch_enum_values($pdo, 'acknowledgements', 'entity_type');
//     $commentEnums = fetch_enum_values($pdo, 'comments', 'entity_type');
//     $attachEnums  = fetch_enum_values($pdo, 'attachments', 'entity_type');

//     // أفضل تخمين لقيم enum (لو جدولك فيه قيم مختلفة)
//     $ACK_REQ = pick_enum($ackEnums, ['REQUEST'], 'REQUEST');
//     $ACK_TASK = pick_enum($ackEnums, ['HANDOVER_TASK','TASK','HANDOVER'], 'HANDOVER_TASK');
//     $ACK_INSTR_M = pick_enum($ackEnums, ['INSTR_M','INSTRUCTION_MANAGER','INSTRUCTION_MANAGERS','INSTRUCTION'], 'INSTRUCTION');
//     $ACK_INSTR_D = pick_enum($ackEnums, ['INSTR_D','INSTRUCTION_DEPARTMENT','INSTRUCTION_FOR_DEPARTMENTS','INSTRUCTION'], 'INSTRUCTION');

//     $CMT_REQ = pick_enum($commentEnums, ['REQUEST'], 'REQUEST');
//     $ATT_REQ = pick_enum($attachEnums,  ['REQUEST'], 'REQUEST');

//     $items = [];

//     // helper: build IN placeholders
//     $inPlaceholders = function(array $ids, string $prefix='p'): array {
//         $ph = [];
//         $bind = [];
//         foreach ($ids as $i => $val) {
//             $k = ':' . $prefix . $i;
//             $ph[] = $k;
//             $bind[$k] = (int)$val;
//         }
//         return [$ph, $bind];
//     };

//     // -------------------------
//     // A) Pending Requests
//     // -------------------------
//     $whereDep = '';
//     $bind = [':hotel' => $hotel_id, ':status' => 'PENDING'];

//     if (!$isGM) {
//         if (count($depIds) === 0) {
//             // staff/manager لازم يكون له dep_ids علشان يشوف
//             // هنرجّع فاضي بدل ما نكسر
//             $depIds = [-1];
//         }
//         [$ph, $b] = $inPlaceholders($depIds, 'd');
//         $whereDep = ' AND gr.dep_id IN (' . implode(',', $ph) . ')';
//         $bind = array_merge($bind, $b);
//     }

//     $sqlReq = "
//         SELECT
//             gr.req_id,
//             gr.status,
//             gr.created_at,
//             gr.sla_minutes,
//             gr.details,
//             gr.reason_id,
//             gr.finished_at,
//             gr.hotel_id,
//             gr.dep_id,
//             gr.room_id,

//             u.full_name AS created_by_name,
//             r.room_no,
//             IFNULL(rt.type_name,'') AS type_name,
//             rs.reason_name,
//             rs.reason_group,

//             IFNULL(c.comments_count, 0) AS comments_count,
//             IFNULL(a.attachments_count, 0) AS images_count

//         FROM guest_requests gr
//         LEFT JOIN users u ON u.user_id = gr.created_by
//         LEFT JOIN rooms r ON r.room_id = gr.room_id
//         LEFT JOIN room_types rt ON rt.type_id = r.type_id
//         LEFT JOIN reasons rs ON rs.reason_id = gr.reason_id

//         LEFT JOIN (
//             SELECT entity_id, COUNT(*) AS comments_count
//             FROM comments
//             WHERE entity_type = :cmt_req AND is_deleted = 0
//             GROUP BY entity_id
//         ) c ON c.entity_id = gr.req_id

//         LEFT JOIN (
//             SELECT entity_id, COUNT(*) AS attachments_count
//             FROM attachments
//             WHERE entity_type = :att_req
//             GROUP BY entity_id
//         ) a ON a.entity_id = gr.req_id

//         WHERE gr.hotel_id = :hotel
//           AND gr.status = :status
//           $whereDep
//         ORDER BY gr.created_at DESC
//         LIMIT $limit
//     ";
//     $bind[':cmt_req'] = $CMT_REQ;
//     $bind[':att_req'] = $ATT_REQ;

//     $st = $pdo->prepare($sqlReq);
//     $st->execute($bind);
//     foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
//         $items[] = [
//             'entity_type' => 'REQUEST',
//             'entity_id'   => (int)$r['req_id'],
//             'sort_time'   => $r['created_at'],
//             'payload'     => $r,
//         ];
//     }

//     // -------------------------
//     // B) OPEN Handover Tasks
//     // -------------------------
//     $bindT = [':hotel' => $hotel_id, ':status' => 'OPEN'];
//     $whereDepT = '';

//     if (!$isGM) {
//         [$phT, $bT] = $inPlaceholders($depIds, 'td');
//         $whereDepT = ' AND ht.dep_id IN (' . implode(',', $phT) . ')';
//         $bindT = array_merge($bindT, $bT);
//     }

//     $sqlTask = "
//         SELECT
//             ht.task_id,
//             ht.hotel_id,
//             ht.dep_id,
//             ht.reported_by,
//             ht.created_by,
//             cu.full_name AS created_by_name,
//             ht.title,
//             ht.task_text,
//             ht.notify_at,
//             ht.created_at,
//             ht.status,
//             ht.done_by,
//             du.full_name AS done_by_name,
//             ht.done_at
//         FROM handover_tasks ht
//         LEFT JOIN users cu ON cu.user_id = ht.created_by
//         LEFT JOIN users du ON du.user_id = ht.done_by
//         WHERE ht.hotel_id = :hotel
//           AND ht.status   = :status
//           $whereDepT
//         ORDER BY ht.notify_at DESC
//         LIMIT $limit
//     ";
//     $st = $pdo->prepare($sqlTask);
//     $st->execute($bindT);
//     foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
//         $items[] = [
//             'entity_type' => 'HANDOVER_TASK',
//             'entity_id'   => (int)$r['task_id'],
//             'sort_time'   => $r['notify_at'],   // الأحدث فوق حسب notify_at
//             'payload'     => $r,
//         ];
//     }

//     // -------------------------
//     // C) Instructions not acknowledged
//     // - STAFF: instructions_for_departments فقط
//     // - MANAGER: الاثنين (managers + departments)
//     // - GM: يشوف كل شيء (الاتنين بدون dep فلتر)
//     // -------------------------

//     // C1) instructions_for_departments
//     $bindID = [':hotel' => $hotel_id, ':uid' => $user_id, ':ack_type' => $ACK_INSTR_D];
//     $whereDepID = '';

//     if (!$isGM) {
//         [$phID, $bID] = $inPlaceholders($depIds, 'id');
//         $whereDepID = ' AND ifd.target_dep_id IN (' . implode(',', $phID) . ')';
//         $bindID = array_merge($bindID, $bID);
//     }

//     // staff/manager: يشوفوا تعليمات أقسامهم فقط
//     // GM: بدون فلتر dep
//     if ($role === 'STAFF' || $role === 'MANAGER' || $isGM) {
//         $sqlInstrD = "
//             SELECT
//                 ifd.instr_d_id,
//                 ifd.hotel_id,
//                 ifd.target_dep_id,
//                 ifd.created_by,
//                 ifd.reported_by_user_id,
//                 ifd.source_manager_instruction_id,
//                 ifd.content,
//                 ifd.notes,
//                 ifd.allow_comments,
//                 ifd.is_archived,
//                 ifd.created_at,
//                 u1.full_name AS created_by_name,
//                 u2.full_name AS reported_by_name
//             FROM instructions_for_departments ifd
//             LEFT JOIN users u1 ON u1.user_id = ifd.created_by
//             LEFT JOIN users u2 ON u2.user_id = ifd.reported_by_user_id
//             WHERE ifd.hotel_id = :hotel
//               AND ifd.is_archived = 0
//               $whereDepID
//               AND NOT EXISTS (
//                   SELECT 1
//                   FROM acknowledgements a
//                   WHERE a.user_id = :uid
//                     AND a.entity_type = :ack_type
//                     AND a.entity_id = ifd.instr_d_id
//               )
//             ORDER BY ifd.created_at DESC
//             LIMIT $limit
//         ";
//         $st = $pdo->prepare($sqlInstrD);
//         $st->execute($bindID);
//         foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
//             $items[] = [
//                 'entity_type' => 'INSTRUCTION_D',
//                 'entity_id'   => (int)$r['instr_d_id'],
//                 'sort_time'   => $r['created_at'],
//                 'payload'     => $r,
//             ];
//         }
//     }

//     // C2) instructions_managers (MANAGER + GM فقط)
//     if ($role === 'MANAGER' || $isGM) {
//         $sqlInstrM = "
//             SELECT
//                 im.instr_m_id,
//                 im.hotel_id,
//                 im.created_by,
//                 im.content,
//                 im.allow_comments,
//                 im.is_archived,
//                 im.created_at,
//                 u.full_name AS created_by_name
//             FROM instructions_managers im
//             LEFT JOIN users u ON u.user_id = im.created_by
//             WHERE im.hotel_id = :hotel
//               AND im.is_archived = 0
//               AND NOT EXISTS (
//                   SELECT 1
//                   FROM acknowledgements a
//                   WHERE a.user_id = :uid
//                     AND a.entity_type = :ack_type
//                     AND a.entity_id = im.instr_m_id
//               )
//             ORDER BY im.created_at DESC
//             LIMIT $limit
//         ";
//         $st = $pdo->prepare($sqlInstrM);
//         $st->execute([
//             ':hotel' => $hotel_id,
//             ':uid' => $user_id,
//             ':ack_type' => $ACK_INSTR_M
//         ]);
//         foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
//             $items[] = [
//                 'entity_type' => 'INSTRUCTION_M',
//                 'entity_id'   => (int)$r['instr_m_id'],
//                 'sort_time'   => $r['created_at'],
//                 'payload'     => $r,
//             ];
//         }
//     }

//     // -------------------------
//     // Sort + Limit
//     // -------------------------
//     usort($items, function($a, $b) {
//         // sort_time datetime string
//         return strcmp((string)$b['sort_time'], (string)$a['sort_time']);
//     });

//     if (count($items) > $limit) {
//         $items = array_slice($items, 0, $limit);
//     }

//     json_ok([
//         'user' => [
//             'user_id' => (int)$user['user_id'],
//             'full_name' => $user['full_name'],
//             'role' => $role,
//             'hotel_id' => $hotel_id,
//             'dep_ids' => $depIds,
//         ],
//         'items' => $items
//     ], 'OK');

// } catch (Throwable $e) {
//     json_fail('Server error', $e->getMessage());
// }
