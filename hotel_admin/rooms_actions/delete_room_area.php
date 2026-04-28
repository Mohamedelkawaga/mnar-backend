<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

ini_set('display_errors', '0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    json_fail('Method not allowed');
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    json_fail('Invalid JSON body');
}

$current_user_id = (int)($auth_user['user_id'] ?? 0);
$current_hotel_id = (int)($auth_user['hotel_id'] ?? 0);
$current_role = (string)($auth_user['role'] ?? '');

$area_id = (int)($input['area_id'] ?? 0);

if ($current_user_id <= 0 || $current_hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
}
if ($current_role !== 'HOTEL_ADMIN') {
    http_response_code(403);
    json_fail('Only HOTEL_ADMIN allowed');
}
if ($area_id <= 0) {
    http_response_code(400);
    json_fail('area_id is required');
}

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_areas WHERE area_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$area_id, $current_hotel_id]);
    if ((int)$stmt->fetchColumn() === 0) {
        http_response_code(404);
        json_fail('Area not found');
    }

    $stmt = $pdo->prepare("UPDATE room_areas SET is_active = 0 WHERE area_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$area_id, $current_hotel_id]);

    json_ok([], 'Room area deactivated');
} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}