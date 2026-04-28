<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

try {

    // -----------------------------
    // Auth Data
    // -----------------------------
    $current_user_id = (int)$auth_user['user_id'];
    $hotel_id = (int)$auth_user['hotel_id'];
    $role = (string)($auth_user['role'] ?? '');

    // -----------------------------
    // Security Check
    // -----------------------------
    if ($role !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN allowed');
    }

    // -----------------------------
    // Get All Hotel Admins
    // (include active + inactive)
    // -----------------------------
    $stmt = $pdo->prepare("
        SELECT 
            user_id,
            full_name,
            username,
            email,
            phone,
            role,
            is_active,
            created_at
        FROM users
        WHERE hotel_id = ?
          AND role = 'HOTEL_ADMIN'
        ORDER BY user_id ASC
    ");
    $stmt->execute([$hotel_id]);

    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // -----------------------------
    // Detect Main Admin (first by ID)
    // -----------------------------
    $main_admin_id = 0;

    if (!empty($users)) {
        $main_admin_id = (int)$users[0]['user_id'];
    }

    // -----------------------------
    // Add Flags for UI
    // -----------------------------
    foreach ($users as &$u) {
        $uid = (int)$u['user_id'];

        $u['is_main_admin'] = ($uid === $main_admin_id) ? 1 : 0;

        // 🔥 هل يقدر المستخدم الحالي يحذفه
        $u['can_delete'] = (
            $uid !== $main_admin_id && // مش main admin
            $current_user_id <= $uid   // مش أقدم منه
        ) ? 1 : 0;
    }
    unset($u);

    // -----------------------------
    // Response
    // -----------------------------
    json_ok('OK', [
        'current_user_id' => $current_user_id,
        'main_admin_id'   => $main_admin_id,
        'count'           => count($users),
        'users'           => $users
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', [
        'error' => $e->getMessage()
    ]);
}