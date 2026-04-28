<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string
{
    return trim((string)($v ?? ''));
}

function read_json_body(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        $cached = [];
        return $cached;
    }

    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

function input_param(string $key)
{
    if (isset($_GET[$key])) {
        return $_GET[$key];
    }

    if (isset($_POST[$key])) {
        return $_POST[$key];
    }

    $json = read_json_body();
    return $json[$key] ?? null;
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $section = strv(input_param('section'));
    if ($section === '') {
        json_fail('section is required', 400);
    }

    $role = strtoupper(strv(
        input_param('role')
        ?? $auth_user['role']
        ?? $auth_user['user_role']
        ?? ''
    ));

    // $dep_raw = input_param('dep_id');
    // $dep_id = 0;

    // if ($dep_raw !== null && strv($dep_raw) !== '' && ctype_digit(strv($dep_raw))) {
    //     $dep_id = (int)$dep_raw;
    // } else {
    //     $dep_id = (int)(
    //         $auth_user['dep_id']
    //         ?? $auth_user['department_id']
    //         ?? 0
    //     );
    // }

    $sql = "
        SELECT
            report_id,
            report_name,
            section,
            title,
            description,
            endpointPath,
            report_role,
         
            is_active,
            created_at
        FROM reports
        WHERE section = :section
          AND is_active = 1
          AND (
                (report_role IS NULL)
                OR (report_role IS NOT NULL AND report_role = :role)
             
              )
        ORDER BY
            CASE
                WHEN report_role = :role  THEN 1
              
             
                ELSE 2
            END,
            title ASC,
            report_id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':section' => $section,
        ':role'    => $role,
    
    ]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($rows as &$row) {
        $row['report_id'] = isset($row['report_id']) ? (int)$row['report_id'] : 0;
     //   $row['dep_id'] = isset($row['dep_id']) && $row['dep_id'] !== null ? (int)$row['dep_id'] : null;
        $row['is_active'] = isset($row['is_active']) ? (int)$row['is_active'] : 0;
    }
    unset($row);

    json_ok($rows);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}