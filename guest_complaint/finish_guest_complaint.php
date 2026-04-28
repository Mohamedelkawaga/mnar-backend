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

    $complaint_id = (int)($data['complaint_id'] ?? 0);
    if ($complaint_id <= 0) {
        json_fail('Invalid complaint_id', 400);
    }

    $finish_details = strv($data['finish_details'] ?? '');
    if ($finish_details === '') {
        json_fail('finish_details required', 400);
    }

    $stmt = $pdo->prepare("
        SELECT complaint_id, created_by, room_id
        FROM guest_complaint
        WHERE complaint_id = :complaint_id
          AND hotel_id = :hotel_id
          AND state = 'open'
        LIMIT 1
    ");
    $stmt->execute([
        ':complaint_id' => $complaint_id,
        ':hotel_id'     => $hotel_id,
    ]);

    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$complaint) {
        json_fail('Complaint not found or already finished', 400);
    }

    $created_by = (int)($complaint['created_by'] ?? 0);
    $room_id    = (int)($complaint['room_id'] ?? 0);

    $stmt = $pdo->prepare("
        UPDATE guest_complaint
        SET state = 'finish',
            finish_by = :finish_by,
            finish_at = NOW(),
            finish_details = :finish_details
        WHERE complaint_id = :complaint_id
          AND hotel_id = :hotel_id
          AND state = 'open'
        LIMIT 1
    ");

    $stmt->execute([
        ':finish_by'      => $user_id,
        ':finish_details' => $finish_details,
        ':complaint_id'   => $complaint_id,
        ':hotel_id'       => $hotel_id,
    ]);

    if ($stmt->rowCount() < 1) {
        json_fail('No changes made', 400);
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

        $actor_name = strv($stName->fetchColumn());
        if ($actor_name === '') {
            $actor_name = 'User #' . $user_id;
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
                    OR u.user_id = :created_by
                  )
        ");
        $stUsers->execute([
            ':hotel_id'   => $hotel_id,
            ':created_by' => $created_by,
        ]);

        $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {
            $body = 'Complaint finished by ' . $actor_name . ' | Room #' . $room_id;

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'GUEST_COMPLAINT',
                'entity_id'     => $complaint_id,
                'title'         => 'Guest Complaint Finished',
                'body'          => $body,
                'notif_type'    => 'UPDATED',
                'event_key'     => "GUEST_COMPLAINT:{$complaint_id}:UPDATED:FINISH",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // do not block finish if notifications fail
    }

    json_ok([
        'complaint_id' => $complaint_id,
        'finish_by'    => $user_id,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}