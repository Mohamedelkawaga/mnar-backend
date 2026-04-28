<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

ini_set('display_errors', '0');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        json_fail('Method not allowed');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        http_response_code(400);
        json_fail('Invalid JSON data');
    }

    $executor_user_id = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($executor_user_id <= 0 || $hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    // Check if user is HOTEL_ADMIN (داخل الفندق الحالي)
    $stmt = $pdo->prepare("SELECT role, is_active FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$executor_user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) {
        http_response_code(401);
        json_fail('User not found');
    }

    if ((int)($executor['is_active'] ?? 0) !== 1) {
        http_response_code(403);
        json_fail('Account is inactive');
    }

    if (($executor['role'] ?? '') !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN can view departments');
    }

    // Departments are global (no hotel_id column)
    $stmt = $pdo->prepare("
        SELECT
            dep_id,
            dep_name,
            is_active,
            created_at
        FROM departments
        WHERE is_active = 1
        ORDER BY dep_name
    ");
    $stmt->execute();

    $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($departments)) {
        json_ok([], 'No active departments found');
    }

    json_ok($departments, 'Departments retrieved successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}