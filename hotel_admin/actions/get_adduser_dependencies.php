<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

// ✅ منع ظهور warnings/notices في الـ output
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

try {

    // ✅ بيانات المستخدم من auth_required.php
    $executor_user_id = (int)($auth_user['user_id'] ?? 0);
    $hotel_id         = (int)($auth_user['hotel_id'] ?? 0);
    $role             = (string)($auth_user['role'] ?? '');

    // ✅ تحقق أساسي
    if ($executor_user_id <= 0 || $hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
        exit;
    }

    // ✅ صلاحية الوصول (HOTEL_ADMIN فقط)
    if ($role !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Access denied');
        exit;
    }

    // -------------------- POSITIONS --------------------
    $stmt = $pdo->prepare("
        SELECT
            position_id,
            position_name,
            position_category,
            position_role
        FROM positions
        WHERE is_active = 1
        ORDER BY position_id ASC
    ");
    $stmt->execute();
    $posRaw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $positions = [];
    foreach ($posRaw as $p) {
        $positions[] = [
            'position_id'       => (int)($p['position_id'] ?? 0),
            'position_name'     => strv($p['position_name']),
            'position_category' => isset($p['position_category'])
                ? strv($p['position_category'])
                : null,
            'position_role'     => strv($p['position_role']),
        ];
    }

    // -------------------- DEPARTMENTS --------------------
    $departments = [];

    try {
        // ✅ محاولة بفلترة hotel_id
        $stmt = $pdo->prepare("
            SELECT dep_id, dep_name
            FROM departments
            WHERE hotel_id = ?
              AND (is_active = 1 OR is_active IS NULL)
            ORDER BY dep_id ASC
        ");
        $stmt->execute([$hotel_id]);
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    } catch (Throwable $e) {

        try {
            // fallback بدون hotel_id
            $stmt = $pdo->prepare("
                SELECT dep_id, dep_name
                FROM departments
                WHERE (is_active = 1 OR is_active IS NULL)
                ORDER BY dep_id ASC
            ");
            $stmt->execute();
            $departments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        } catch (Throwable $e2) {

            // fallback أخير
            $stmt = $pdo->prepare("
                SELECT dep_id, dep_name
                FROM departments
                ORDER BY dep_id ASC
            ");
            $stmt->execute();
            $departments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }

    $formatted_departments = [];
    foreach ($departments as $d) {
        $formatted_departments[] = [
            'dep_id'   => (int)($d['dep_id'] ?? 0),
            'dep_name' => strv($d['dep_name']),
        ];
    }

    // -------------------- RESPONSE --------------------
    json_ok([
        'positions'   => $positions,
        'departments' => $formatted_departments,
        'meta' => [
            'hotel_id'     => $hotel_id,
            'generated_at' => date('Y-m-d H:i:s'),
        ]
    ], 'Dependencies loaded successfully');

} catch (Throwable $e) {

    http_response_code(500);
    json_fail('Server error');
    exit;
}