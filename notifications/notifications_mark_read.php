<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $notif_id = (int)($data['notif_id'] ?? 0);

    if ($notif_id <= 0) {
        json_fail('Invalid data', 400);
    }

    $st = $pdo->prepare("
        UPDATE notifications
        SET is_read = 1,
            read_at = IFNULL(read_at, NOW()),
            updated_at = NOW()
        WHERE notif_id = :id
          AND hotel_id = :hotel
          AND user_id  = :user
        LIMIT 1
    ");
    $st->execute([
        ':id' => $notif_id,
        ':hotel' => $hotel_id,
        ':user' => $user_id,
    ]);

    if ($st->rowCount() === 0) {
        json_fail('Notification not found', 404);
    }

    json_ok(['notif_id' => $notif_id], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}