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

    $room_id = (int)($data['room_id'] ?? 0);
    if ($room_id <= 0) {
        json_fail('Invalid room_id', 400);
    }

    $details = strv($data['details'] ?? '');
    if ($details === '') {
        json_fail('Details are required', 400);
    }

    $reviewer = null;
    if (array_key_exists('reviewer', $data) && (int)$data['reviewer'] > 0) {
        $reviewer = (int)$data['reviewer'];
    }

    $dep_id = null;
    if (array_key_exists('dep_id', $data) && (int)$data['dep_id'] > 0) {
        $dep_id = (int)$data['dep_id'];
    }

    $helper_comment = strv($data['helper_comment'] ?? '');
    if ($helper_comment === '') {
        $helper_comment = null;
    }

    $stmt = $pdo->prepare("
        SELECT room_id
        FROM rooms
        WHERE room_id = :room_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':room_id'  => $room_id,
        ':hotel_id' => $hotel_id,
    ]);

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        json_fail('Room not found', 400);
    }

    if ($dep_id !== null) {
        $stmt = $pdo->prepare("
            SELECT dep_id
            FROM departments
            WHERE dep_id = :dep_id
              AND is_active = 1
            LIMIT 1
        ");
        $stmt->execute([
            ':dep_id' => $dep_id,
        ]);

        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid department', 400);
        }
    }

    if ($reviewer !== null) {
        $stmt = $pdo->prepare("
            SELECT user_id
            FROM users
            WHERE user_id = :user_id
              AND is_active = 1
            LIMIT 1
        ");
        $stmt->execute([
            ':user_id' => $reviewer,
        ]);

        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid reviewer', 400);
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO guest_complaint
        (
            hotel_id,
            created_by,
            created_at,
            room_id,
            details,
            state,
            reviewer,
            dep_id,
            helper_comment
        )
        VALUES
        (
            :hotel_id,
            :created_by,
            NOW(),
            :room_id,
            :details,
            'open',
            :reviewer,
            :dep_id,
            :helper_comment
        )
    ");

    $stmt->execute([
        ':hotel_id'       => $hotel_id,
        ':created_by'     => $user_id,
        ':room_id'        => $room_id,
        ':details'        => $details,
        ':reviewer'       => $reviewer,
        ':dep_id'         => $dep_id,
        ':helper_comment' => $helper_comment,
    ]);

    $complaint_id = (int)$pdo->lastInsertId();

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

        $creator_name = strv($stName->fetchColumn());
        if ($creator_name === '') {
            $creator_name = 'User #' . $user_id;
        }

        $stUsers = $pdo->prepare("
            SELECT DISTINCT u.user_id
            FROM users u
            LEFT JOIN users_departments ud
                ON ud.user_id = u.user_id
               AND ud.hotel_id = u.hotel_id
            WHERE u.hotel_id = :hotel_id
              AND u.is_active = 1
              AND (
                    ud.dep_id = 14
                    OR u.role IN ('MANAGER', 'GM')
                  )
        ");
        $stUsers->execute([
            ':hotel_id' => $hotel_id,
        ]);

        $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {
            $body = 'Complaint added by ' . $creator_name . ' | Room #' . $room_id;

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'GUEST_COMPLAINT',
                'entity_id'     => $complaint_id,
                'title'         => 'New Guest Complaint',
                'body'          => $body,
                'notif_type'    => 'ADDED_NEW',
                'event_key'     => "GUEST_COMPLAINT:{$complaint_id}:ADDED_NEW",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // do not block insert if notifications fail
    }

    json_ok([
        'complaint_id' => $complaint_id,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}