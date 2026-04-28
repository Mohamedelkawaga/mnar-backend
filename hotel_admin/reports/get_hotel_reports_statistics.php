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

    // Identity from token only (company standard)
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($user_id <= 0 || $hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    // HOTEL_ADMIN only
    $stmt = $pdo->prepare("
        SELECT role, is_active
        FROM users
        WHERE user_id = ? AND hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) {
        http_response_code(401);
        json_fail('User not found or no access to this hotel');
    }

    if ((int)($executor['is_active'] ?? 0) !== 1) {
        http_response_code(403);
        json_fail('Account is inactive');
    }

    if (($executor['role'] ?? '') !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN can access this report');
    }

    // ========== Hotel info ==========
    $stmt = $pdo->prepare("
        SELECT
            hotel_id,
            hotel_name,
            country,
            city,
            email
        FROM hotels
        WHERE hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$hotel_id]);
    $hotel = $stmt->fetch(PDO::FETCH_ASSOC);

    $hotel_info = [
        'hotel_id'   => $hotel_id,
        'hotel_name' => $hotel['hotel_name'] ?? null,
        'country'    => $hotel['country'] ?? null,
        'city'       => $hotel['city'] ?? null,
        'email'      => $hotel['email'] ?? null,
    ];

    // ========== Report meta ==========
    $report_title_en = 'Hotel System Users Inventory Report';
    $report_title_ar = 'تقرير حصر مستخدمي النظام في الفندق';

    $generated_at = date('Y-m-d H:i:s');
    $report_date  = date('Y-m-d');
    $report_time  = date('H:i:s');

    // ========== Statistics ==========
    // 1) Total active users (excluding HOTEL_ADMIN)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total_active_users
        FROM users
        WHERE hotel_id = ?
          AND is_active = 1
          AND role != 'HOTEL_ADMIN'
    ");
    $stmt->execute([$hotel_id]);
    $total_active_users = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total_active_users'] ?? 0);

    // 2) Total inactive users (excluding HOTEL_ADMIN)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total_inactive_users
        FROM users
        WHERE hotel_id = ?
          AND is_active = 0
          AND role != 'HOTEL_ADMIN'
    ");
    $stmt->execute([$hotel_id]);
    $total_inactive_users = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total_inactive_users'] ?? 0);

    // 3) Count users by main roles (ACTIVE only)
    $stmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN role = 'GM' THEN 1 ELSE 0 END) AS gm_count,
            SUM(CASE WHEN role = 'MANAGER' THEN 1 ELSE 0 END) AS manager_count,
            SUM(CASE WHEN role = 'STAFF' THEN 1 ELSE 0 END) AS staff_count
        FROM users
        WHERE hotel_id = ?
          AND is_active = 1
          AND role != 'HOTEL_ADMIN'
    ");
    $stmt->execute([$hotel_id]);
    $role_counts = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $gm_count = (int)($role_counts['gm_count'] ?? 0);
    $manager_count = (int)($role_counts['manager_count'] ?? 0);
    $staff_count = (int)($role_counts['staff_count'] ?? 0);

    // 4) Users without department (ACTIVE only, excluding HOTEL_ADMIN, and no users_departments row)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as users_without_dept
        FROM users u
        WHERE u.hotel_id = ?
          AND u.is_active = 1
          AND u.role != 'HOTEL_ADMIN'
          AND NOT EXISTS (
              SELECT 1
              FROM users_departments ud
              WHERE ud.user_id = u.user_id
                AND ud.hotel_id = u.hotel_id
          )
    ");
    $stmt->execute([$hotel_id]);
    $users_without_dept = (int)($stmt->fetch(PDO::FETCH_ASSOC)['users_without_dept'] ?? 0);

    // 5) Total departments (based on assignments in this hotel)
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT ud.dep_id) as total_departments
        FROM users_departments ud
        WHERE ud.hotel_id = ?
    ");
    $stmt->execute([$hotel_id]);
    $total_departments = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total_departments'] ?? 0);

    // 6) Departments with active users count (departments table is GLOBAL => join by dep_id only)
    $stmt = $pdo->prepare("
        SELECT
            d.dep_id,
            d.dep_name,
            COUNT(DISTINCT ud.user_id) as user_count
        FROM users_departments ud
        INNER JOIN departments d ON ud.dep_id = d.dep_id
        INNER JOIN users u ON ud.user_id = u.user_id AND u.hotel_id = ud.hotel_id
        WHERE ud.hotel_id = ?
          AND u.is_active = 1
          AND u.role != 'HOTEL_ADMIN'
        GROUP BY d.dep_id, d.dep_name
        ORDER BY d.dep_name
    ");
    $stmt->execute([$hotel_id]);
    $departments_with_users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 7) Role distribution (ACTIVE only, excluding HOTEL_ADMIN)
    $stmt = $pdo->prepare("
        SELECT role, COUNT(*) as count
        FROM users
        WHERE hotel_id = ?
          AND is_active = 1
          AND role != 'HOTEL_ADMIN'
        GROUP BY role
        ORDER BY role
    ");
    $stmt->execute([$hotel_id]);
    $roles_distribution = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $statistics = [
        'hotel' => $hotel_info,
        'report' => [
            'title_en' => $report_title_en,
            'title_ar' => $report_title_ar,
            'generated_at' => $generated_at,
            'report_date' => $report_date,
            'report_time' => $report_time,
        ],
        'users_statistics' => [
            'total_active_users' => $total_active_users,
            'total_inactive_users' => $total_inactive_users,
            'gm_count' => $gm_count,
            'manager_count' => $manager_count,
            'staff_count' => $staff_count,
            'users_without_department' => $users_without_dept,
        ],
        'departments_statistics' => [
            'total_departments' => $total_departments,
            'departments' => $departments_with_users,
        ],
        'roles_distribution' => $roles_distribution,
        'summary' => [
            'total_users' => $total_active_users,
            'total_departments' => $total_departments,
            'users_per_department_avg' => $total_departments > 0
                ? round($total_active_users / $total_departments, 2)
                : 0
        ]
    ];

    json_ok($statistics, 'Hotel statistics retrieved successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}