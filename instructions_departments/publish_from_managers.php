<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/notifications.php';

try {
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $role     = (string)($auth_user['role'] ?? '');

    if ($user_id <= 0 || $hotel_id <= 0 || $role === '') {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    if ($role !== 'MANAGER') {
        json_fail('Not authorized to repost');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    if (empty($data['target_dep_id'])) {
        json_fail('target_dep_id is required');
    }
    if (empty($data['source_manager_instruction_id'])) {
        json_fail('source_manager_instruction_id is required');
    }

    $target_dep_id = (int)$data['target_dep_id'];
    $source_id     = (int)$data['source_manager_instruction_id'];
    $notes         = isset($data['notes']) ? trim((string)$data['notes']) : null;

    $chk = $pdo->prepare("
        SELECT COUNT(*)
        FROM users_departments
        WHERE user_id = :user_id
          AND hotel_id = :hotel_id
          AND (dep_id = :target_dep_id OR dep_id = 1)
    ");
    $chk->execute([
        ':user_id'       => $user_id,
        ':hotel_id'      => $hotel_id,
        ':target_dep_id' => $target_dep_id,
    ]);

    if ((int)$chk->fetchColumn() === 0) {
        json_fail('You are not assigned to this department');
    }

    $src = $pdo->prepare("
        SELECT instr_m_id, created_by, content, allow_comments, is_archived
        FROM instructions_managers
        WHERE instr_m_id = :id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $src->execute([
        ':id'       => $source_id,
        ':hotel_id' => $hotel_id,
    ]);

    $row = $src->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_fail('Source instruction not found');
    }
    if ((int)$row['is_archived'] === 1) {
        json_fail('Source instruction is archived');
    }

    $stmt = $pdo->prepare("
        INSERT INTO instructions_for_departments
            (
                hotel_id,
                target_dep_id,
                created_by,
                reported_by_user_id,
                source_manager_instruction_id,
                content,
                notes,
                allow_comments
            )
        VALUES
            (
                :hotel_id,
                :target_dep_id,
                :created_by,
                :reported_by_user_id,
                :source_id,
                :content,
                :notes,
                :allow_comments
            )
    ");

    try {
        $stmt->execute([
            ':hotel_id'            => $hotel_id,
            ':target_dep_id'       => $target_dep_id,
            ':created_by'          => $user_id,
            ':reported_by_user_id' => (int)$row['created_by'],
            ':source_id'           => $source_id,
            ':content'             => (string)$row['content'],
            ':notes'               => $notes,
            ':allow_comments'      => (int)$row['allow_comments'],
        ]);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
            json_fail('Already reposted');
        }
        throw $e;
    }

    $new_id = (int)$pdo->lastInsertId();

    try {
        $stName = $pdo->prepare("
            SELECT full_name
            FROM users
            WHERE user_id = :uid
            LIMIT 1
        ");
        $stName->execute([':uid' => $user_id]);

        $creator_name = trim((string)$stName->fetchColumn());
        if ($creator_name === '') {
            $creator_name = 'User #' . $user_id;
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
            $body = "Instruction reposted by {$creator_name}";

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'DEPARTMENT_INSTRUCTION',
                'entity_id'     => $new_id,
                'title'         => 'New Department Instruction',
                'body'          => $body,
                'notif_type'    => 'ADDED_NEW',
                'event_key'     => "DEPARTMENT_INSTRUCTION:{$new_id}:ADDED_NEW",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // do not block insert if notifications fail
    }

    json_ok([
        'instruction_id' => $new_id,
    ], 'Reposted successfully');

} catch (Throwable $e) {
    json_fail($e->getMessage());
}