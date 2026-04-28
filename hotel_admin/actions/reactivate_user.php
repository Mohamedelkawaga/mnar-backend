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
    $position_id = (int)($data['position_id'] ?? 0);
    $dep_id = (int)($data['dep_id'] ?? 0); // optional

    if ($user_id <= 0) json_fail('User ID is required');
    if ($hotel_id <= 0) json_fail('Hotel ID is required');
    if ($target_user_id <= 0) json_fail('Target User ID is required');
    if ($position_id <= 0) json_fail('position_id is required');

    $stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) json_fail('User not found in this hotel');
    if ($executor['role'] !== 'HOTEL_ADMIN') json_fail('Only HOTEL_ADMIN can reactivate users');
    if ($target_user_id === $user_id) json_fail('Cannot reactivate yourself');

    $stmt = $pdo->prepare("
        SELECT user_id, full_name, username, role, is_active, hotel_id
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$target_user_id]);
    $target_user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$target_user) json_fail('Target user not found');

    $stmt = $pdo->prepare("
        SELECT position_id, position_role, is_active
        FROM positions
        WHERE position_id = ?
        LIMIT 1
    ");
    $stmt->execute([$position_id]);
    $pos = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pos) json_fail('Position not found');
    if ((int)($pos['is_active'] ?? 0) !== 1) json_fail('Position is inactive');

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            UPDATE users
            SET is_active = 1, hotel_id = ?, updated_at = NOW(), updated_by = ?
            WHERE user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$hotel_id, $user_id, $target_user_id]);

        if ($dep_id > 0) {
            $stmt = $pdo->prepare("
                SELECT dep_id FROM users_departments
                WHERE user_id = ? AND hotel_id = ? AND dep_id = ?
                LIMIT 1
            ");
            $stmt->execute([$target_user_id, $hotel_id, $dep_id]);
            $exists = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$exists) {
                $stmt = $pdo->prepare("
                    INSERT INTO users_departments (user_id, hotel_id, dep_id, is_primary, position_id, created_by, created_at)
                    VALUES (?, ?, ?, 0, ?, ?, NOW())
                ");
                $stmt->execute([$target_user_id, $hotel_id, $dep_id, $position_id, $user_id]);
            }
        }

        $stmt = $pdo->prepare("
            UPDATE users_departments
            SET position_id = ?, updated_at = NOW(), updated_by = ?
            WHERE user_id = ? AND hotel_id = ?
        ");
        $stmt->execute([$position_id, $user_id, $target_user_id, $hotel_id]);

        $pdo->commit();
        json_ok('User reactivated successfully');
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_fail('Server error', ['error' => $e->getMessage()]);
    }

} catch (Throwable $e) {
    json_fail('Server error', ['error' => $e->getMessage()]);
}