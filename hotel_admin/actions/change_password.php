<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

try {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if ($data === null) {
        json_fail('Invalid JSON data');
    }

    $executor_user_id = (int)$auth_user['user_id'];
    $hotel_id = (int)$auth_user['hotel_id'];

    if (($auth_user['role'] ?? '') !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN can access this endpoint');
    }

    $target_user_id = (int)($data['target_user_id'] ?? 0);
    $target_user_email = trim((string)($data['target_user_email'] ?? ''));
    $new_password = trim((string)($data['new_password'] ?? ''));
    
    if ($target_user_id <= 0) {
        json_fail('Target user_id is required');
    }
    
    if ($new_password === '') {
        json_fail('New password is required');
    }

    // Verify executor is HOTEL_ADMIN in same hotel
    $stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$executor_user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) json_fail('Executor user not found');
    if ($executor['role'] !== 'HOTEL_ADMIN') json_fail('Only HOTEL_ADMIN can change passwords');

    // Verify target user belongs to same hotel
    $stmt = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$target_user_id, $hotel_id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$target) json_fail('Target user not found in this hotel');

    $new_hash = password_hash($new_password, PASSWORD_BCRYPT);

    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$new_hash, $target_user_id, $hotel_id]);

    json_ok('Password changed successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}