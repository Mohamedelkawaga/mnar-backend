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

    // Check if user is HOTEL_ADMIN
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
        json_fail('Only HOTEL_ADMIN can view statistics');
    }

    // Users statistics for this hotel
    $stmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_users,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive_users,
            COUNT(*) AS total_users
        FROM users
        WHERE hotel_id = ?
          AND role != 'HOTEL_ADMIN'
    ");
    $stmt->execute([$hotel_id]);
    $user_stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    // Departments count
    $stmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_departments,
            COUNT(*) AS total_departments
        FROM departments
        WHERE hotel_id = ?
    ");
    $stmt->execute([$hotel_id]);
    $dept_stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    json_ok([
        'users' => [
            'total' => (int)($user_stats['total_users'] ?? 0),
            'active' => (int)($user_stats['active_users'] ?? 0),
            'inactive' => (int)($user_stats['inactive_users'] ?? 0),
        ],
        'departments' => [
            'total' => (int)($dept_stats['total_departments'] ?? 0),
            'active' => (int)($dept_stats['active_departments'] ?? 0),
        ],
    ], 'Counts retrieved successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}