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

$type_name = trim((string)($input['type_name'] ?? ''));
$description = isset($input['description']) ? trim((string)$input['description']) : null;

$has_sort_order = array_key_exists('sort_order', $input);
$sort_order = $has_sort_order ? (int)$input['sort_order'] : 0;

if ($current_user_id <= 0 || $current_hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
}
if ($current_role !== 'HOTEL_ADMIN') {
    http_response_code(403);
    json_fail('Only HOTEL_ADMIN allowed');
}

if ($type_name === '') {
    http_response_code(400);
    json_fail('type_name is required');
}

try {
    if (!$has_sort_order || $sort_order <= 0) {
        $stmt = $pdo->prepare("
            SELECT COALESCE(MAX(sort_order), 0) AS mx
            FROM room_types
            WHERE hotel_id = ? AND is_active = 1
        ");
        $stmt->execute([$current_hotel_id]);
        $mx = (int)($stmt->fetchColumn() ?? 0);
        $sort_order = $mx + 1;
    }

    $stmt = $pdo->prepare("
        INSERT INTO room_types (hotel_id, type_name, description, sort_order, is_active)
        VALUES (?, ?, ?, ?, 1)
    ");
    $stmt->execute([$current_hotel_id, $type_name, $description, $sort_order]);

    json_ok([
        'type_id' => (int)$pdo->lastInsertId(),
        'hotel_id' => $current_hotel_id,
        'sort_order' => $sort_order,
    ], 'Room type created successfully');
} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}