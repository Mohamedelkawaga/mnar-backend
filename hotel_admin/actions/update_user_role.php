<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

try {
    $data = json_decode(file_get_contents('php://input'), true);
    if ($data === null) json_fail('Invalid JSON data');

    $user_id = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    $target_user_id = (int)($data['target_user_id'] ?? 0);
    $new_position_id = (int)($data['new_position_id'] ?? 0);

    if ($user_id <= 0) json_fail('User ID is required');
    if ($hotel_id <= 0) json_fail('Hotel ID is required');
    if ($target_user_id <= 0) json_fail('Target User ID is required');
    if ($new_position_id <= 0) json_fail('New position_id is required');

    $stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) json_fail('User not found in this hotel');
    if ($executor['role'] !== 'HOTEL_ADMIN') json_fail('Only HOTEL_ADMIN can update user position');

    if ($target_user_id === $user_id) json_fail('Cannot update your own role');

    $stmt = $pdo->prepare("
        SELECT user_id, role, is_active
        FROM users
        WHERE user_id = ? AND hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$target_user_id, $hotel_id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$target) json_fail('Target user not found in this hotel');
    if ($target['role'] === 'HOTEL_ADMIN') json_fail('Cannot update HOTEL_ADMIN role');

    $stmt = $pdo->prepare("
        SELECT position_id, position_role, is_active
        FROM positions
        WHERE position_id = ?
        LIMIT 1
    ");
    $stmt->execute([$new_position_id]);
    $pos = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pos) json_fail('Position not found');
    if ((int)($pos['is_active'] ?? 0) !== 1) json_fail('Position is inactive');

    $new_role = (string)($pos['position_role'] ?? '');
    if ($new_role === '') json_fail('Invalid position role');

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            UPDATE users
            SET role = ?, updated_at = NOW(), updated_by = ?
            WHERE user_id = ? AND hotel_id = ?
            LIMIT 1
        ");
        $stmt->execute([$new_role, $user_id, $target_user_id, $hotel_id]);

        $stmt = $pdo->prepare("
            UPDATE users_departments
            SET position_id = ?, updated_at = NOW(), updated_by = ?
            WHERE user_id = ? AND hotel_id = ?
        ");
        $stmt->execute([$new_position_id, $user_id, $target_user_id, $hotel_id]);

        $pdo->commit();
        json_ok('User role updated successfully');
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_fail('Server error', ['error' => $e->getMessage()]);
    }

} catch (Throwable $e) {
    json_fail('Server error', ['error' => $e->getMessage()]);
}