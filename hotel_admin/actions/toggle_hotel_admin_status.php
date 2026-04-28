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

    $current_user_id = (int)$auth_user['user_id'];
    $hotel_id = (int)$auth_user['hotel_id'];

    if (($auth_user['role'] ?? '') !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN allowed');
    }

    $target_user_id = (int)($data['target_user_id'] ?? 0);

    if ($target_user_id <= 0) {
        json_fail('Invalid target user');
    }

    // -----------------------------
    // Get target user
    // -----------------------------
    $stmt = $pdo->prepare("
        SELECT user_id, role, is_active
        FROM users
        WHERE user_id = ? AND hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$target_user_id, $hotel_id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$target) {
        json_fail('User not found');
    }

    if ($target['role'] !== 'HOTEL_ADMIN') {
        json_fail('Target is not HOTEL_ADMIN');
    }

    // -----------------------------
    // Main Admin check
    // -----------------------------
    $stmt = $pdo->prepare("
        SELECT MIN(user_id) as min_id 
        FROM users 
        WHERE hotel_id = ? AND role = 'HOTEL_ADMIN'
    ");
    $stmt->execute([$hotel_id]);
    $main_admin_id = (int)($stmt->fetch(PDO::FETCH_ASSOC)['min_id'] ?? 0);

    if ($target_user_id === $main_admin_id) {
        json_fail('Main admin cannot be modified');
    }

    // -----------------------------
    // Permission check
    // -----------------------------
    if ($current_user_id > $target_user_id) {
        json_fail('You cannot modify this admin');
    }

    // -----------------------------
    // Toggle status
    // -----------------------------
    $new_status = ((int)$target['is_active'] === 1) ? 0 : 1;

    $stmt = $pdo->prepare("
        UPDATE users 
        SET is_active = ?
        WHERE user_id = ? AND hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$new_status, $target_user_id, $hotel_id]);

    json_ok('Status updated', [
        'user_id' => $target_user_id,
        'is_active' => $new_status
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', [
        'error' => $e->getMessage()
    ]);
}