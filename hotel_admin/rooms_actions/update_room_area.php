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
$area_name = trim((string)($input['area_name'] ?? ''));
$dep_id = (int)($input['dep_id'] ?? 0);

$has_sort_order = array_key_exists('sort_order', $input);
$sort_order = $has_sort_order ? (int)$input['sort_order'] : null;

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
if ($area_name === '') {
    http_response_code(400);
    json_fail('area_name is required');
}
if ($dep_id <= 0) {
    http_response_code(400);
    json_fail('dep_id is required');
}

try {
    // Ensure the area belongs to same hotel
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_areas WHERE area_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$area_id, $current_hotel_id]);
    if ((int)$stmt->fetchColumn() === 0) {
        http_response_code(404);
        json_fail('Area not found');
    }

    // validate department
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM departments WHERE dep_id = ? LIMIT 1");
    $stmt->execute([$dep_id]);
    if ((int)$stmt->fetchColumn() === 0) {
        http_response_code(400);
        json_fail('Invalid dep_id');
    }

    if ($has_sort_order) {
        $stmt = $pdo->prepare("
            UPDATE room_areas
            SET area_name = ?, dep_id = ?, sort_order = ?
            WHERE area_id = ? AND hotel_id = ?
            LIMIT 1
        ");
        $stmt->execute([$area_name, $dep_id, $sort_order, $area_id, $current_hotel_id]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE room_areas
            SET area_name = ?, dep_id = ?
            WHERE area_id = ? AND hotel_id = ?
            LIMIT 1
        ");
        $stmt->execute([$area_name, $dep_id, $area_id, $current_hotel_id]);
    }

    json_ok([], 'Updated successfully');
} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}