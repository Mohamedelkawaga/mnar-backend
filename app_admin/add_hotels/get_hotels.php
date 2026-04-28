<?php

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

try {

    $stmt = $pdo->query("
SELECT hotel_id, hotel_name
FROM hotels
WHERE is_active = 1
AND hotel_id != 1
ORDER BY hotel_name ASC
    ");

    json_ok([
        'hotels' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ]);

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}