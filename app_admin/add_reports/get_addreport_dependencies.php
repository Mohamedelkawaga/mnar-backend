<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

try {

    // ✅ auth user
    $user_id = (int)($auth_user['user_id'] ?? 0);

    if ($user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    // -----------------------------------
    // GET DEPARTMENTS
    // -----------------------------------


    // -----------------------------------
    // REPORT ROLES (STATIC)
    // -----------------------------------
    $report_roles = [
        'STAFF',
        'MANAGER',
        'GM',
        'HOTEL_ADMIN'
    ];

    // -----------------------------------
    // RESPONSE
    // -----------------------------------
    json_ok([

        'report_roles' => $report_roles,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}