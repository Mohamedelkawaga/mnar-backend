<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/notifications.php';

try {
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $role     = strtoupper(trim((string)($auth_user['role'] ?? '')));

    if ($user_id <= 0 || $hotel_id <= 0) {
        json_fail('Not authorized', 401);
    }

    if (!in_array($role, ['MANAGER', 'GM', 'HOTEL_ADMIN'], true)) {
        json_fail('Not authorized', 403);
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    if (empty($data['instruction_id']) || !isset($data['is_archived'])) {
        json_fail('Invalid request', 400);
    }

    $instruction_id = (int)$data['instruction_id'];
    $is_archived    = ((int)$data['is_archived'] === 1) ? 1 : 0;

    if ($instruction_id <= 0) {
        json_fail('instruction_id is required', 400);
    }

    $st = $pdo->prepare("
        SELECT
            instr_d_id,
            hotel_id,
            target_dep_id,
            created_by,
            content,
            is_archived
        FROM instructions_for_departments
        WHERE instr_d_id = :id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $st->execute([
        ':id'       => $instruction_id,
        ':hotel_id' => $hotel_id,
    ]);

    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_fail('Instruction not found', 404);
    }

    $target_dep_id = (int)($row['target_dep_id'] ?? 0);
    $old_archived  = (int)($row['is_archived'] ?? 0);

    $isAllowed = false;

    if (in_array($role, ['GM', 'HOTEL_ADMIN'], true)) {
        $isAllowed = true;
    } elseif ($role === 'MANAGER') {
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

        $isAllowed = ((int)$chk->fetchColumn() > 0);
    }

    if (!$isAllowed) {
        json_fail('Not allowed', 403);
    }

    if ($old_archived === $is_archived) {
        json_ok([
            'instruction_id' => $instruction_id,
            'is_archived'    => $is_archived,
        ], 'No changes');
    }

    $stmt = $pdo->prepare("
        UPDATE instructions_for_departments
        SET is_archived = :is_archived
        WHERE instr_d_id = :id
          AND hotel_id = :hotel_id
    ");
    $stmt->execute([
        ':is_archived' => $is_archived,
        ':id'          => $instruction_id,
        ':hotel_id'    => $hotel_id,
    ]);

    if ($stmt->rowCount() === 0) {
        json_fail('Instruction not found', 404);
    }

    try {
        $stName = $pdo->prepare("
            SELECT full_name
            FROM users
            WHERE user_id = :uid
              AND hotel_id = :hotel_id
            LIMIT 1
        ");
        $stName->execute([
            ':uid'      => $user_id,
            ':hotel_id' => $hotel_id,
        ]);

        $actor_name = trim((string)$stName->fetchColumn());
        if ($actor_name === '') {
            $actor_name = 'User #' . $user_id;
        }

        $stUsers = $pdo->prepare("
            SELECT DISTINCT ud.user_id
            FROM users_departments ud
            INNER JOIN users u
                ON u.user_id = ud.user_id
               AND u.hotel_id = ud.hotel_id
            WHERE ud.hotel_id = :hotel_id
              AND ud.dep_id = :dep_id
              AND u.is_active = 1
        ");
        $stUsers->execute([
            ':hotel_id' => $hotel_id,
            ':dep_id'   => $target_dep_id,
        ]);

        $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {
            $title = $is_archived === 1
                ? 'Department Instruction Archived'
                : 'Department Instruction Reopened';

            $body = $is_archived === 1
                ? 'Instruction archived by ' . $actor_name
                : 'Instruction reopened by ' . $actor_name;

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'DEPARTMENT_INSTRUCTION',
                'entity_id'     => $instruction_id,
                'title'         => $title,
                'body'          => $body,
                'notif_type'    => $is_archived === 1 ? 'CANCELED' : 'REOPENED',
                'event_key'     => $is_archived === 1
                    ? "DEPARTMENT_INSTRUCTION:{$instruction_id}:CANCELED"
                    : "DEPARTMENT_INSTRUCTION:{$instruction_id}:REOPENED",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // do not block update if notifications fail
    }

    json_ok([
        'instruction_id' => $instruction_id,
        'is_archived'    => $is_archived,
    ], 'Instruction updated');

} catch (Throwable $e) {
    error_log('toggle_department_instruction_archive error: ' . $e->getMessage());
    json_fail('Server error');
}