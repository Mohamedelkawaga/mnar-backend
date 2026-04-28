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
        json_fail('Not authorized');
    }

    $allowedRoles = ['MANAGER', 'GM', 'HOTEL_ADMIN'];
    if (!in_array($role, $allowedRoles, true)) {
        json_fail('Not authorized to add instructions');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $content = trim((string)($data['content'] ?? ''));
    $allow_comments = (int)($data['allow_comments'] ?? 1);

    if ($content === '') {
        json_fail('Content is required');
    }

    $allow_comments = ($allow_comments === 1) ? 1 : 0;

    $stmt = $pdo->prepare("
        INSERT INTO instructions_managers
            (hotel_id, created_by, content, allow_comments, is_archived)
        VALUES
            (:hotel_id, :created_by, :content, :allow_comments, 0)
    ");
    $stmt->execute([
        ':hotel_id'       => $hotel_id,
        ':created_by'     => $user_id,
        ':content'        => $content,
        ':allow_comments' => $allow_comments,
    ]);

    $new_id = (int)$pdo->lastInsertId();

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

        $creator_name = trim((string)$stName->fetchColumn());
        if ($creator_name === '') {
            $creator_name = 'User #' . $user_id;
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
            $body = "Instruction added by {$creator_name}";

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'MANAGER_INSTRUCTION',
                'entity_id'     => $new_id,
                'title'         => 'New Manager Instruction',
                'body'          => $body,
                'notif_type'    => 'ADDED_NEW',
                'event_key'     => "MANAGER_INSTRUCTION:{$new_id}:ADDED_NEW",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // do not block insert if notifications fail
    }

    json_ok([
        'instr_m_id'     => $new_id,
        'allow_comments' => $allow_comments,
    ], 'Instruction added');

} catch (Exception $e) {
    error_log('add_manager_instruction error: ' . $e->getMessage());
    json_fail('Server error');
}