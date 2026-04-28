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

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS total_rooms
        FROM rooms
        WHERE hotel_id = :hotel_id
          AND is_active = 1
    ");
    $stmt->execute([
        ':hotel_id' => $hotel_id,
    ]);

    $total_rooms = (int)($stmt->fetchColumn() ?? 0);

    json_ok([
        'total_rooms' => $total_rooms,
    ], 'OK');

} catch (Throwable $e) {
    json_fail('Server error', 500);
}