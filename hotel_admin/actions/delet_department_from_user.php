<?php


declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

try {
    $data = json_decode(file_get_contents('php://input'), true);

    if ($data === null) json_fail('Invalid JSON data');

    $executor_user_id = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    $target_user_id = (int)($data['target_user_id'] ?? 0);
    $dep_id = (int)($data['dep_id'] ?? 0);

    if ($executor_user_id <= 0) json_fail('Executor user_id is required');
    if ($hotel_id <= 0) json_fail('Hotel ID is required');
    if ($target_user_id <= 0) json_fail('Target user ID is required');
    if ($dep_id <= 0) json_fail('Department ID is required');

    $stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$executor_user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) json_fail('Executor user not found in this hotel');
    if ($executor['role'] !== 'HOTEL_ADMIN') json_fail('Only HOTEL_ADMIN can remove departments from users');

    $stmt = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$target_user_id, $hotel_id]);
    $target_user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$target_user) json_fail('Target user not found in this hotel');

    $stmt = $pdo->prepare("
        SELECT ud.dep_id, ud.is_primary, d.dep_name
        FROM users_departments ud
        LEFT JOIN departments d ON ud.dep_id = d.dep_id
        WHERE ud.user_id = ? AND ud.hotel_id = ? AND ud.dep_id = ?
        LIMIT 1
    ");
    $stmt->execute([$target_user_id, $hotel_id, $dep_id]);
    $department = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$department) json_fail('User does not have this department');

    $was_primary = (int)$department['is_primary'];

    $stmt = $pdo->prepare("
        DELETE FROM users_departments
        WHERE user_id = ? AND hotel_id = ? AND dep_id = ?
    ");
    $stmt->execute([$target_user_id, $hotel_id, $dep_id]);

    if ($stmt->rowCount() === 0) json_fail('Failed to delete department');

    if ($was_primary === 1) {
        $stmt = $pdo->prepare("
            SELECT dep_id
            FROM users_departments
            WHERE user_id = ? AND hotel_id = ?
            LIMIT 1
        ");
        $stmt->execute([$target_user_id, $hotel_id]);
        $other = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($other) {
            $stmt = $pdo->prepare("
                UPDATE users_departments
                SET is_primary = 1
                WHERE user_id = ? AND hotel_id = ? AND dep_id = ?
                LIMIT 1
            ");
            $stmt->execute([$target_user_id, $hotel_id, (int)$other['dep_id']]);
        }
    }

    json_ok('Department deleted successfully');

} catch (Throwable $e) {
    json_fail('Server error: ' . $e->getMessage());
}