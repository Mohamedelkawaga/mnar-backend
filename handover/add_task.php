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
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $dep_id = (int)($data['dep_id'] ?? 0);

    $room_id_raw = $data['room_id'] ?? null;
    $room_id = null;
    if ($room_id_raw !== null && $room_id_raw !== '' && (int)$room_id_raw > 0) {
        $room_id = (int)$room_id_raw;
    }

    $reported_by = strv($data['reported_by'] ?? '');
    $title       = strv($data['title'] ?? '');
    $task_text   = strv($data['task_text'] ?? '');
    $notify_at   = strv($data['notify_at'] ?? '');

    if ($dep_id <= 0 || $title === '' || $task_text === '' || $notify_at === '') {
        json_fail('Invalid data', 400);
    }

    $ts = strtotime($notify_at);
    if ($ts === false) {
        json_fail('Invalid notify_at format', 400);
    }

    $notify_at_mysql = date('Y-m-d H:i:s', $ts);

    $stmt = $pdo->prepare("
        INSERT INTO handover_tasks
        (
            hotel_id,
            dep_id,
            title,
            room_id,
            task_text,
            reported_by,
            created_by,
            notify_at,
            status,
            created_at
        )
        VALUES
        (
            :hotel_id,
            :dep_id,
            :title,
            :room_id,
            :task_text,
            :reported_by,
            :created_by,
            :notify_at,
            'OPEN',
            NOW()
        )
    ");

    $stmt->execute([
        ':hotel_id'    => $hotel_id,
        ':dep_id'      => $dep_id,
        ':title'       => $title,
        ':room_id'     => $room_id,
        ':task_text'   => $task_text,
        ':reported_by' => $reported_by,
        ':created_by'  => $user_id,
        ':notify_at'   => $notify_at_mysql,
    ]);

    $task_id = (int)$pdo->lastInsertId();

    try {
        $stName = $pdo->prepare("
            SELECT full_name
            FROM users
            WHERE user_id = :uid
              AND hotel_id = :hid
            LIMIT 1
        ");
        $stName->execute([
            ':uid' => $user_id,
            ':hid' => $hotel_id,
        ]);

        $creator_full_name = strv($stName->fetchColumn());
        if ($creator_full_name === '') {
            $creator_full_name = 'User #' . $user_id;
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
            ':dep_id'   => $dep_id,
        ]);

        $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {
            $body = "Created by {$creator_full_name} | {$title} | {$notify_at_mysql}";

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'HANDOVER',
                'entity_id'     => $task_id,
                'title'         => 'New Handover Task',
                'body'          => $body,
                'notif_type'    => 'CREATED',
                'event_key'     => "HANDOVER:{$task_id}:CREATED",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // Never fail creation because notification broadcast failed.
    }

    json_ok([
        'task_id' => $task_id,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}