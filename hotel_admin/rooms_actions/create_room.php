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

$current_user_id  = (int)($auth_user['user_id'] ?? 0);
$current_hotel_id = (int)($auth_user['hotel_id'] ?? 0);
$current_role     = (string)($auth_user['role'] ?? '');

$room_no = trim((string)($input['room_no'] ?? ''));
$type_id = (int)($input['type_id'] ?? 0);
$area_id = (int)($input['area_id'] ?? 0);

if ($current_user_id <= 0 || $current_hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
}
if ($current_role !== 'HOTEL_ADMIN') {
    http_response_code(403);
    json_fail('Only HOTEL_ADMIN allowed');
}

if ($room_no === '') {
    http_response_code(400);
    json_fail('room_no is required');
}
if ($type_id <= 0) {
    http_response_code(400);
    json_fail('type_id is required');
}
if ($area_id <= 0) {
    http_response_code(400);
    json_fail('area_id is required');
}

try {
    // Validate type belongs to hotel and active
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_types WHERE type_id = ? AND hotel_id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$type_id, $current_hotel_id]);
    if ((int)$stmt->fetchColumn() === 0) {
        http_response_code(400);
        json_fail('Invalid type_id');
    }

    // Validate area belongs to hotel and active
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_areas WHERE area_id = ? AND hotel_id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$area_id, $current_hotel_id]);
    if ((int)$stmt->fetchColumn() === 0) {
        http_response_code(400);
        json_fail('Invalid area_id');
    }

    // Prevent duplicate room_no within hotel
    $stmt = $pdo->prepare("SELECT room_id FROM rooms WHERE room_no = ? AND hotel_id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$room_no, $current_hotel_id]);
    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        http_response_code(409);
        json_fail('Room number already exists in this hotel');
    }

    $stmt = $pdo->prepare("
        INSERT INTO rooms (hotel_id, type_id, area_id, room_no, is_active, created_at)
        VALUES (?, ?, ?, ?, 1, NOW())
    ");
    $stmt->execute([$current_hotel_id, $type_id, $area_id, $room_no]);

    json_ok(['room_id' => (int)$pdo->lastInsertId()], 'Room created successfully');
} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}