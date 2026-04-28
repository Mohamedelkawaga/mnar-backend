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

// التحقق من الحقول المطلوبة
$required_fields = ['user_id', 'dep_id', 'is_primary'];
foreach ($required_fields as $field) {
    if (!isset($input[$field])) {
        http_response_code(400);
        json_fail("Required field '$field' is missing");
    }
}

$current_user_id = (int)($auth_user['user_id'] ?? ($input['creator_user_id'] ?? 0));
$current_hotel_id = (int)($auth_user['hotel_id'] ?? ($input['creator_hotel_id'] ?? 0));
$current_role = trim((string)($auth_user['role'] ?? ($input['creator_role'] ?? '')));

$target_user_id = (int)$input['user_id'];
$department_id = (int)$input['dep_id'];
$new_is_primary = (int)$input['is_primary'];

if (!in_array($new_is_primary, [0, 1])) {
    http_response_code(400);
    json_fail('is_primary must be 0 or 1');
}

try {
    // ===== 1. التحقق من المستخدم المنشئ =====
    $stmt = $pdo->prepare("
        SELECT user_id, hotel_id, role, is_active
        FROM users 
        WHERE user_id = :user_id 
        AND hotel_id = :hotel_id 
        LIMIT 1
    ");
    $stmt->execute([
        ':user_id' => $current_user_id,
        ':hotel_id' => $current_hotel_id
    ]);
    $creator = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$creator) {
        http_response_code(401);
        json_fail('Creator user not found');
    }

    if ((int)$creator['is_active'] !== 1) {
        http_response_code(403);
        json_fail('Creator account is inactive');
    }

    // فقط HOTEL_ADMIN أو المستخدم نفسه يمكنه تعديل أقسامه
    $is_self = ($current_user_id === $target_user_id);

    if (!$is_self && ($creator['role'] ?? '') !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN or the user themselves can update departments');
    }

    // ===== 2. التحقق من الربط بين المستخدم والقسم =====
    $stmt = $pdo->prepare("
        SELECT 
            ud.is_primary as current_is_primary,
            u.full_name,
            d.dep_name
        FROM users_departments ud
        INNER JOIN users u ON ud.user_id = u.user_id
        INNER JOIN departments d ON ud.dep_id = d.dep_id
        WHERE ud.user_id = :user_id 
        AND ud.hotel_id = :hotel_id 
        AND ud.dep_id = :dep_id
        LIMIT 1
    ");
    $stmt->execute([
        ':user_id' => $target_user_id,
        ':hotel_id' => $current_hotel_id,
        ':dep_id' => $department_id
    ]);
    $department_assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$department_assignment) {
        http_response_code(404);
        json_fail('User does not have this department assigned');
    }

    $current_is_primary = (int)$department_assignment['current_is_primary'];

    if ($current_is_primary === $new_is_primary) {
        json_ok([
            'message' => 'No changes made',
            'department' => [
                'user_id' => $target_user_id,
                'user_name' => (string)$department_assignment['full_name'],
                'dep_id' => $department_id,
                'dep_name' => (string)$department_assignment['dep_name'],
                'hotel_id' => $current_hotel_id,
                'is_primary' => $current_is_primary
            ]
        ]);
    }

    // ===== 3. إذا new_is_primary = 1 => اجعل باقي الأقسام is_primary = 0 =====
    if ($new_is_primary === 1) {
        $stmt = $pdo->prepare("
            UPDATE users_departments
            SET is_primary = 0, updated_at = NOW(), updated_by = :updated_by
            WHERE user_id = :user_id
            AND hotel_id = :hotel_id
        ");
        $stmt->execute([
            ':updated_by' => $current_user_id,
            ':user_id' => $target_user_id,
            ':hotel_id' => $current_hotel_id
        ]);
    }

    // ===== 4. تحديث القسم المطلوب =====
    $stmt = $pdo->prepare("
        UPDATE users_departments
        SET is_primary = :is_primary, updated_at = NOW(), updated_by = :updated_by
        WHERE user_id = :user_id
        AND hotel_id = :hotel_id
        AND dep_id = :dep_id
        LIMIT 1
    ");
    $stmt->execute([
        ':is_primary' => $new_is_primary,
        ':updated_by' => $current_user_id,
        ':user_id' => $target_user_id,
        ':hotel_id' => $current_hotel_id,
        ':dep_id' => $department_id
    ]);

    json_ok([
        'message' => 'Department updated successfully',
        'department' => [
            'user_id' => $target_user_id,
            'dep_id' => $department_id,
            'hotel_id' => $current_hotel_id,
            'is_primary' => $new_is_primary,
            'updated_by' => $current_user_id
        ]
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}