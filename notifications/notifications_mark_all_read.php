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
        UPDATE notifications
        SET is_read = 1,
            read_at = IFNULL(read_at, NOW()),
            updated_at = NOW()
        WHERE hotel_id = :hotel
          AND user_id  = :user
          AND is_read  = 0
    ");
    $st->execute([
        ':hotel' => $hotel_id,
        ':user' => $user_id,
    ]);

    json_ok([
        'marked' => (int)$st->rowCount(),
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}