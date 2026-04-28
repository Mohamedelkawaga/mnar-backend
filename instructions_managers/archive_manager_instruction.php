<?php
require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/notifications.php';

try {
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $role     = (string)($auth_user['role'] ?? '');

    if ($user_id <= 0 || $hotel_id <= 0) {
        json_fail('Not authorized', 401);
    }

    $allowedRoles = ['MANAGER', 'GM', 'HOTEL_ADMIN'];
    if (!in_array($role, $allowedRoles, true)) {
        json_fail('Not authorized');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    if (empty($data['instruction_id']) || !isset($data['is_archived'])) {
        json_fail('Invalid request');
    }

    $instruction_id = (int)$data['instruction_id'];
    $is_archived    = ((int)$data['is_archived'] === 1) ? 1 : 0;

    $st = $pdo->prepare("
        SELECT
            instr_m_id,
            hotel_id,
            created_by,
            content,
            is_archived
        FROM instructions_managers
        WHERE instr_m_id = :id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $st->execute([
        ':id'       => $instruction_id,
        ':hotel_id' => $hotel_id,
    ]);

    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_fail('Instruction not found');
    }

    $created_by   = (int)($row['created_by'] ?? 0);
    $old_archived = (int)($row['is_archived'] ?? 0);

    $isAllowed = false;

    if ($user_id === $created_by || in_array($role, ['GM', 'HOTEL_ADMIN'], true)) {
        $isAllowed = true;
    }

    if (!$isAllowed) {
        json_fail('Not allowed or instruction not found');
    }

    if ($old_archived === $is_archived) {
        json_ok([
            'instruction_id' => $instruction_id,
            'is_archived'    => $is_archived,
        ], 'No changes');
    }

    $stmt = $pdo->prepare("
        UPDATE instructions_managers
        SET is_archived = :is_archived
        WHERE instr_m_id = :id
          AND hotel_id = :hotel_id
    ");

    $stmt->execute([
        ':is_archived' => $is_archived,
        ':id'          => $instruction_id,
        ':hotel_id'    => $hotel_id,
    ]);

    if ($stmt->rowCount() === 0) {
        json_fail('Not allowed or instruction not found');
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
            SELECT DISTINCT u.user_id
            FROM users u
            WHERE u.hotel_id = :hotel_id
              AND u.is_active = 1
              AND u.role IN ('MANAGER', 'GM')
        ");
        $stUsers->execute([
            ':hotel_id' => $hotel_id,
        ]);

        $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {
            $title = $is_archived === 1
                ? 'Manager Instruction Archived'
                : 'Manager Instruction Reopened';

            $body = $is_archived === 1
                ? 'Instruction archived by ' . $actor_name
                : 'Instruction reopened by ' . $actor_name;

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'MANAGER_INSTRUCTION',
                'entity_id'     => $instruction_id,
                'title'         => $title,
                'body'          => $body,
                'notif_type'    => $is_archived === 1 ? 'CANCELED' : 'REOPENED',
                'event_key'     => $is_archived === 1
                    ? "MANAGER_INSTRUCTION:{$instruction_id}:CANCELED"
                    : "MANAGER_INSTRUCTION:{$instruction_id}:REOPENED",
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

} catch (Exception $e) {
    json_fail($e->getMessage());
}