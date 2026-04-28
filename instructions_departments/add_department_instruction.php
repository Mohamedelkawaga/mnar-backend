<?php
require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/notifications.php'; // ✅

try {

    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $role     = (string)($auth_user['role'] ?? '');

    if ($user_id <= 0 || $hotel_id <= 0) {
        json_fail('Not authorized');
    }

    $allowedRoles = ['MANAGER','GM','HOTEL_ADMIN'];

    if (!in_array($role,$allowedRoles,true)) {
        json_fail('Not authorized to post department instructions');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data) {
        $data = $_POST;
    }

    $content = trim((string)($data['content'] ?? ''));
    $allow_comments = (int)($data['allow_comments'] ?? 1);
    $target_dep_id = (int)($data['target_dep_id'] ?? 0);

    if ($target_dep_id <= 0) {
        json_fail('target_dep_id is required');
    }

    if ($content === '') {
        json_fail('Content is required');
    }

    $allow_comments = ($allow_comments === 1) ? 1 : 0;

    // ------------------------------------------------------------
    // Manager must belong to department
    // ------------------------------------------------------------

    if ($role === 'MANAGER') {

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
            json_fail('Not authorized for this department');
        }
    }

    // ------------------------------------------------------------
    // INSERT instruction
    // ------------------------------------------------------------

    $stmt = $pdo->prepare("
        INSERT INTO instructions_for_departments
            (hotel_id, target_dep_id, created_by, reported_by_user_id, source_manager_instruction_id, content, allow_comments, is_archived)
        VALUES
            (:hotel_id, :target_dep_id, :created_by, NULL, NULL, :content, :allow_comments, 0)
    ");

    $stmt->execute([
        ':hotel_id'       => $hotel_id,
        ':target_dep_id'  => $target_dep_id,
        ':created_by'     => $user_id,
        ':content'        => $content,
        ':allow_comments' => $allow_comments,
    ]);

    $new_id = (int)$pdo->lastInsertId();

    // ------------------------------------------------------------
    // SEND NOTIFICATION TO ALL USERS IN DEPARTMENT
    // ------------------------------------------------------------

    try {

        // creator name
        $stName = $pdo->prepare("
            SELECT full_name
            FROM users
            WHERE user_id = :uid
            LIMIT 1
        ");
        $stName->execute([':uid'=>$user_id]);

        $creator_name = trim((string)$stName->fetchColumn());
        if ($creator_name === '') {
            $creator_name = 'User #' . $user_id;
        }

        // users in department
        $stUsers = $pdo->prepare("
            SELECT user_id
            FROM users_departments
            WHERE hotel_id = :hotel
              AND dep_id = :dep
        ");

        $stUsers->execute([
            ':hotel'=>$hotel_id,
            ':dep'=>$target_dep_id
        ]);

        $userIds = array_map('intval',$stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {

            $body = "Instruction added by {$creator_name}";

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'DEPARTMENT_INSTRUCTION',
                'entity_id'     => $new_id,
                'title'         => 'New Department Instruction',
                'body'          => $body,
                'notif_type'    => 'ADDED_NEW',
                'event_key'     => "DEP_INSTR:{$new_id}:ADDED"
            ];

            notif_broadcast($pdo,$userIds,$base);
        }

    } catch(Throwable $e2) {
        // do not block insert if notifications fail
    }

    // ------------------------------------------------------------

    json_ok([
        'instr_d_id'     => $new_id,
        'target_dep_id'  => $target_dep_id,
        'allow_comments' => $allow_comments,
    ],'Department instruction added');

} catch (Exception $e) {

    error_log('add_department_instruction error: '.$e->getMessage());
    json_fail('Server error');

}