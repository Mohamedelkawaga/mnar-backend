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

    $st = $pdo->prepare("
        SELECT COUNT(*) AS c
        FROM notifications
        WHERE hotel_id = :hotel
          AND user_id  = :user
          AND is_read  = 0
    ");
    $st->execute([
        ':hotel' => $hotel_id,
        ':user' => $user_id,
    ]);

    $count = (int)($st->fetchColumn() ?: 0);

    json_ok(['count' => $count], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}