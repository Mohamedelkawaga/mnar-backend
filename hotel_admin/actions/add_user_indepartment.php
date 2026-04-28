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
    $department_id  = (int)($data['department_id'] ?? 0);
    $is_primary     = (int)($data['is_primary'] ?? 0);

    // optional (Flutter currently may not send it)
    $position_id_in = (int)($data['position_id'] ?? 0);
    $position_id    = ($position_id_in > 0) ? $position_id_in : null;

    if ($target_user_id <= 0) {
        json_fail('Target user_id is required');
    }
    if ($department_id <= 0) {
        json_fail('Department ID is required');
    }

    // Verify executor is HOTEL_ADMIN in same hotel
    $stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$executor_user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) json_fail('Executor user not found');
    if (($executor['role'] ?? '') !== 'HOTEL_ADMIN') json_fail('Only HOTEL_ADMIN can add users to departments');

    // Verify target user belongs to same hotel
    $stmt = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$target_user_id, $hotel_id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$target) json_fail('Target user not found in this hotel');

    // Optional position validation (if provided)
    if ($position_id !== null) {
        $stmt = $pdo->prepare("SELECT position_id, is_active FROM positions WHERE position_id = ? LIMIT 1");
        $stmt->execute([$position_id]);
        $pos = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$pos) json_fail('Position not found');
        if ((int)($pos['is_active'] ?? 0) !== 1) json_fail('Position is not active');
    }

    // If primary, unset other primaries for this user (scoped by hotel)
    if ($is_primary === 1) {
        $stmt = $pdo->prepare("UPDATE users_departments SET is_primary = 0 WHERE user_id = ? AND hotel_id = ?");
        $stmt->execute([$target_user_id, $hotel_id]);
    }

    // Insert relation (FIX: placeholders count + use is_primary variable + allow NULL position_id)
    $stmt = $pdo->prepare("
        INSERT INTO users_departments (user_id, hotel_id, dep_id, is_primary, position_id, created_by)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $target_user_id,
        $hotel_id,
        $department_id,
        $is_primary,
        $position_id,       // NULL if not provided
        $executor_user_id
    ]);

    json_ok('User added to department successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}