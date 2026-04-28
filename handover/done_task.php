<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/notifications.php';

function strv($v): string
{
    return trim((string)($v ?? ''));
}

try {
    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $task_id = (int)($data['task_id'] ?? 0);
    $dep_id  = (int)($data['dep_id'] ?? 0);

    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($task_id <= 0 || $dep_id <= 0 || $hotel_id <= 0 || $user_id <= 0) {
        json_fail('Invalid data', 400);
    }

    $pdo->beginTransaction();

    $st = $pdo->prepare("
        SELECT task_id, status, created_by, title
        FROM handover_tasks
        WHERE task_id = :id
          AND hotel_id = :hotel
          AND dep_id = :dep
        LIMIT 1
    ");
    $st->execute([
        ':id'    => $task_id,
        ':hotel' => $hotel_id,
        ':dep'   => $dep_id,
    ]);

    $task = $st->fetch(PDO::FETCH_ASSOC);
    if (!$task) {
        $pdo->rollBack();
        json_fail('Task not found', 404);
    }

    $status = strtoupper(strv($task['status'] ?? ''));
    if ($status !== 'OPEN') {
        $pdo->rollBack();
        json_fail('Task is not OPEN', 400);
    }

    $task_title = strv($task['title'] ?? '');

    $up = $pdo->prepare("
        UPDATE handover_tasks
        SET status = 'DONE',
            done_at = NOW(),
            done_by = :user
        WHERE task_id = :id
          AND hotel_id = :hotel
          AND dep_id = :dep
          AND status = 'OPEN'
    ");

    $up->execute([
        ':user'  => $user_id,
        ':id'    => $task_id,
        ':hotel' => $hotel_id,
        ':dep'   => $dep_id,
    ]);

    if ($up->rowCount() === 0) {
        $pdo->rollBack();
        json_fail('Task not found or not allowed', 403);
    }

    $us = $pdo->prepare("
        SELECT full_name
        FROM users
        WHERE user_id = :uid
          AND hotel_id = :hid
        LIMIT 1
    ");
    $us->execute([
        ':uid' => $user_id,
        ':hid' => $hotel_id,
    ]);

    $full_name = strv($us->fetchColumn());
    if ($full_name === '') {
        $full_name = 'User #' . $user_id;
    }

    $comment_text = "Task completed by {$full_name}.";

    $c = $pdo->prepare("
        INSERT INTO comments
        (
            hotel_id,
            entity_type,
            entity_id,
            user_id,
            parent_id,
            preset_key,
            comment_text,
            source_type,
            created_at,
            is_deleted
        )
        VALUES
        (
            :hotel_id,
            'HANDOVER',
            :entity_id,
            :user_id,
            NULL,
            'UPDATED',
            :comment_text,
            'MNAR_SYSTEM',
            NOW(),
            0
        )
    ");
    $c->execute([
        ':hotel_id'     => $hotel_id,
        ':entity_id'    => $task_id,
        ':user_id'      => $user_id,
        ':comment_text' => $comment_text,
    ]);

    try {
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
            ':dep_id'   => $dep_id,
        ]);

        $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {
            $body = 'Task "' . $task_title . '" was completed by ' . $full_name . '.';

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'HANDOVER',
                'entity_id'     => $task_id,
                'title'         => 'Handover Task Completed',
                'body'          => $body,
                'notif_type'    => 'UPDATED',
                'event_key'     => "HANDOVER:{$task_id}:UPDATED:DONE",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // Never fail completion because notification broadcast failed.
    }

    $pdo->commit();

    json_ok([
        'task_id'      => $task_id,
        'comment_text' => $comment_text,
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_fail($e->getMessage(), 200);
}