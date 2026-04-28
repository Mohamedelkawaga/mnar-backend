<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/counter_helper.php';

try {
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $role     = (string)($auth_user['role'] ?? '');

    if ($user_id <= 0 || $hotel_id <= 0) {
        json_fail('Not authorized');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $target_dep_id = (int)($data['target_dep_id'] ?? 0);
    if ($target_dep_id <= 0) {
        json_fail('target_dep_id is required');
    }

    $limit = (int)($data['limit'] ?? 30);
    if ($limit <= 0) {
        $limit = 30;
    }
    if ($limit > 100) {
        $limit = 100;
    }

    $offset = (int)($data['offset'] ?? 0);
    if ($offset < 0) {
        $offset = 0;
    }

    if ($role === 'STAFF' || $role === 'MANAGER') {
        $chk = $pdo->prepare("
            SELECT COUNT(*)
            FROM users_departments
            WHERE user_id = :user_id
              AND hotel_id = :hotel_id
              AND (dep_id = :dep_id OR dep_id = 1)
        ");
        $chk->execute([
            ':user_id'  => $user_id,
            ':hotel_id' => $hotel_id,
            ':dep_id'   => $target_dep_id,
        ]);

        if ((int)$chk->fetchColumn() <= 0) {
            json_fail('Not authorized to view this department');
        }
    } else {
        $allowed = ['GM', 'HOTEL_ADMIN'];
        if (!in_array($role, $allowed, true)) {
            json_fail('Not authorized');
        }
    }

    $sql = "
        SELECT
            df.instr_d_id,
            df.hotel_id,
            df.target_dep_id,
            df.created_by,
            df.reported_by_user_id,
            df.source_manager_instruction_id,
            df.content,
            df.notes,
            df.allow_comments,
            df.is_archived,
            df.created_at,

            u1.full_name AS created_by_name,
            p1.position_name AS created_by_position,
            d1.dep_name AS created_by_department,

            u2.full_name AS reported_by_name,
            p2.position_name AS reported_by_position,
            d2.dep_name AS reported_by_department

        FROM instructions_for_departments df
        JOIN users u1
            ON u1.user_id = df.created_by

        LEFT JOIN users_departments ud1
               ON ud1.user_id = u1.user_id
              AND ud1.hotel_id = df.hotel_id
              AND ud1.is_primary = 1
        LEFT JOIN departments d1
               ON d1.dep_id = ud1.dep_id
        LEFT JOIN positions p1
               ON p1.position_id = ud1.position_id

        LEFT JOIN users u2
               ON u2.user_id = df.reported_by_user_id
        LEFT JOIN users_departments ud2
               ON ud2.user_id = u2.user_id
              AND ud2.hotel_id = df.hotel_id
              AND ud2.is_primary = 1
        LEFT JOIN departments d2
               ON d2.dep_id = ud2.dep_id
        LEFT JOIN positions p2
               ON p2.position_id = ud2.position_id

        WHERE df.hotel_id = :hotel_id
          AND df.target_dep_id = :target_dep_id
          AND df.is_archived = 1

        ORDER BY df.instr_d_id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':hotel_id', $hotel_id, PDO::PARAM_INT);
    $stmt->bindValue(':target_dep_id', $target_dep_id, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (empty($rows)) {
        json_ok([
            'items'  => [],
            'limit'  => $limit,
            'offset' => $offset,
        ]);
    }

    $instructionIds = array_values(array_unique(array_map(
        static fn(array $row): int => (int)($row['instr_d_id'] ?? 0),
        $rows
    )));

    $countersMap = counter_map($pdo, 'DEPARTMENT_INSTRUCTION', $instructionIds, $user_id);

    $in = implode(',', array_fill(0, count($instructionIds), '?'));

    $sqlAssign = "
        SELECT
            a.id AS assignment_id,
            a.entity_id AS instr_d_id,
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
          AND a.entity_type = 'DEPARTMENT_INSTRUCTION'
          AND a.entity_id IN ($in)
        ORDER BY a.entity_id ASC, a.assigned_at DESC, a.id DESC
    ";

    $stmtA = $pdo->prepare($sqlAssign);
    $stmtA->execute(array_merge([$hotel_id], $instructionIds));
    $assignmentsRows = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $assignmentsMap = [];
    foreach ($assignmentsRows as $a) {
        $instructionId = (int)($a['instr_d_id'] ?? 0);
        if (!isset($assignmentsMap[$instructionId])) {
            $assignmentsMap[$instructionId] = [];
        }

        $assignmentsMap[$instructionId][] = [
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
        $instructionId = (int)($row['instr_d_id'] ?? 0);
        $counters = $countersMap[$instructionId] ?? counter_empty_payload();
        $list = $assignmentsMap[$instructionId] ?? [];

        $row['comments_count'] = (int)$counters['comments_count'];
        $row['ack_count'] = (int)$counters['ack_count'];
        $row['attachments_count'] = (int)$counters['attachments_count'];
        $row['assignments_count'] = (int)$counters['assignments_count'];
        $row['is_acked'] = (int)$counters['is_acked'];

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
        'items'  => $rows,
        'limit'  => $limit,
        'offset' => $offset,
    ]);

} catch (Throwable $e) {
    error_log('list_department_instructions_archived error: ' . $e->getMessage());
    json_fail('Server error');
}