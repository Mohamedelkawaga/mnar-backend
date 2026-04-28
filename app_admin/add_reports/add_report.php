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
    // READ INPUT
    // -----------------------------------
    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $report_name = strv($data['report_name'] ?? '');
 
    $section     = strv($data['section'] ?? '');
    $title       = strv($data['title'] ?? '');
    $description = strv($data['description'] ?? '');
    $endpoint    = strv($data['endpointPath'] ?? '');
    $report_role = strv($data['report_role'] ?? '');

    // -----------------------------------
    // VALIDATION (ONLY REQUIRED FIELDS)
    // -----------------------------------
    if ($report_name === '' || $title === '' || $endpoint === '') {
        json_fail('Missing required fields', 400);
    }

    // -----------------------------------
    // OPTIONAL VALIDATION
    // -----------------------------------

    // ✅ section (optional but validated if exists)
    $allowed_sections = [
        'app_admin',
        'daily_reports',
        'distributing_shift',
        'guest_comments',
        'guest_complaints',
        'guest_requests',
        'handover_tasks',
        'hotel_admin',
        'instructions',
        'multi_requests',
    ];

    if ($section !== '' && !in_array($section, $allowed_sections, true)) {
        json_fail('Invalid section', 400);
    }

    // ✅ report_role (optional)
    $allowed_roles = ['STAFF','MANAGER','GM','HOTEL_ADMIN'];

    if ($report_role !== '' && !in_array($report_role, $allowed_roles, true)) {
        json_fail('Invalid report_role', 400);
    }

    // -----------------------------------
    // INSERT
    // -----------------------------------
    $stmt = $pdo->prepare("
        INSERT INTO reports
        (
            report_name,
    
            section,
            title,
            description,
            endpointPath,
            report_role,
            is_active,
            created_at
        )
        VALUES
        (
            :report_name,
   
            :section,
            :title,
            :description,
            :endpoint,
            :report_role,
            1,
            NOW()
        )
    ");

    $stmt->execute([
        ':report_name' => $report_name,
  
        ':section'     => $section !== '' ? $section : null,
        ':title'       => $title,
        ':description' => $description !== '' ? $description : null,
        ':endpoint'    => $endpoint,
        ':report_role' => $report_role !== '' ? $report_role : null,
    ]);

    $report_id = (int)$pdo->lastInsertId();

    // -----------------------------------
    // RESPONSE
    // -----------------------------------
    json_ok([
        'report_id' => $report_id,
    ], 'Report created successfully');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}