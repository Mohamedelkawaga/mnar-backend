<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

try {
    // hotel id from token only
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    if ($hotel_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    // Rooms with their room type names (for autocomplete like: "1001 - Suite")
    $stmt = $pdo->prepare("
        SELECT r.room_id, r.room_no, rt.type_name
        FROM rooms r
        INNER JOIN room_types rt ON rt.type_id = r.type_id
        WHERE r.hotel_id = :hid
          AND (r.is_active = 1 OR r.is_active IS NULL)
        ORDER BY CAST(r.room_no AS UNSIGNED)
    ");
    $stmt->execute([':hid' => $hotel_id]);

    json_ok([
        'rooms' => $stmt->fetchAll(),
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}
