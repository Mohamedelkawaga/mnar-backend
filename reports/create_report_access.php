<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function _s($v): string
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

    $json = json_decode($raw, true);
    $cached = is_array($json) ? $json : [];
    return $cached;
}

function input_param(string $key)
{
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }

    if (array_key_exists($key, $_POST)) {
        return $_POST[$key];
    }

    $json = read_json_body();
    return $json[$key] ?? null;
}

function is_valid_date_ymd(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $dt = DateTime::createFromFormat('Y-m-d', $value);
    return $dt && $dt->format('Y-m-d') === $value;
}

function generate_access_key(): string
{
    return 'RPT_' . bin2hex(random_bytes(24));
}

try {
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($user_id <= 0 || $hotel_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $report_id = (int)(input_param('report_id') ?? 0);
    $section = _s(input_param('section'));
    $role = strtoupper(_s(input_param('role')));
    $dep_id = (int)(input_param('dep_id') ?? 0);

    $from = _s(input_param('from'));
    $to = _s(input_param('to'));
    $lang = strtolower(_s(input_param('lang')));
    $theme = strtolower(_s(input_param('theme')));
    $orientation = strtolower(_s(input_param('orientation')));

    if ($report_id <= 0) {
        json_fail('report_id is required', 400);
    }

    if ($section === '') {
        json_fail('section is required', 400);
    }

    if (!is_valid_date_ymd($from) || !is_valid_date_ymd($to)) {
        json_fail('from and to are required in YYYY-MM-DD format', 400);
    }

    if ($lang !== 'ar' && $lang !== 'en') {
        $lang = 'en';
    }

    if ($theme !== 'print' && $theme !== 'dark') {
        $theme = 'print';
    }

    if ($orientation !== 'portrait' && $orientation !== 'landscape') {
        $orientation = 'portrait';
    }

    $stmtReport = $pdo->prepare("
        SELECT
            report_id,
            report_name,
    
            section,
            title,
            description,
            endpointPath,
            report_role,
            is_active
        FROM reports
        WHERE report_id = :report_id
          AND section = :section
          AND is_active = 1
        LIMIT 1
    ");
    $stmtReport->execute([
        ':report_id' => $report_id,
        ':section' => $section,
    ]);
    $report = $stmtReport->fetch(PDO::FETCH_ASSOC);

    if (!$report) {
        json_fail('Report not found', 404);
    }

    $report_role = strtoupper(_s($report['report_role'] ?? ''));
    // $report_dep_id = isset($report['dep_id']) && $report['dep_id'] !== null
    //     ? (int)$report['dep_id']
    //     : 0;
$report_dep_id = 0;
    $endpoint_path = _s($report['endpointPath'] ?? '');
    if ($endpoint_path === '') {
        json_fail('Report endpoint is missing', 500);
    }

    $allowed = false;

    if ($report_role === '' && $report_dep_id <= 0) {
        $allowed = true;
    }

    if (!$allowed && $report_role !== '' && $report_role === $role) {
        $allowed = true;
    }

    if (!$allowed && $report_dep_id > 0 && $report_dep_id === $dep_id) {
        $allowed = true;
    }

    if (!$allowed) {
        json_fail('Forbidden report access', 403);
    }

    $payload = [
        'report_id' => (int)$report['report_id'],
        'report_name' => _s($report['report_name']),
        'section' => _s($report['section']),
        'title' => _s($report['title']),
        'description' => _s($report['description']),
        'endpoint_path' => $endpoint_path,
        'from' => $from,
        'to' => $to,
        'lang' => $lang,
        'theme' => $theme,
        'orientation' => $orientation,
    //    'dep_id' => $dep_id > 0 ? $dep_id : null,
    ];

    $access_key = generate_access_key();
    $expires_at = date('Y-m-d H:i:s', time() + (15 * 60));

    $stmtInsert = $pdo->prepare("
        INSERT INTO report_access_tokens (
            access_key,
            report_id,
            report_name,
            section,
            endpoint_path,
            user_id,
            hotel_id,
            role,
            dep_id,
            payload_json,
            expires_at,
            is_active,
            created_at
        ) VALUES (
            :access_key,
            :report_id,
            :report_name,
            :section,
            :endpoint_path,
            :user_id,
            :hotel_id,
            :role,
            :dep_id,
            :payload_json,
            :expires_at,
            1,
            NOW()
        )
    ");

    $stmtInsert->execute([
        ':access_key' => $access_key,
        ':report_id' => (int)$report['report_id'],
        ':report_name' => _s($report['report_name']),
        ':section' => _s($report['section']),
        ':endpoint_path' => $endpoint_path,
        ':user_id' => $user_id,
        ':hotel_id' => $hotel_id,
        ':role' => $role,
        ':dep_id' => $dep_id > 0 ? $dep_id : null,
        ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ':expires_at' => $expires_at,
    ]);

    $scheme = 'http';
    if (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    ) {
        $scheme = 'https';
    }

    $host = _s($_SERVER['HTTP_HOST'] ?? 'localhost');
    $base_url = rtrim($scheme . '://' . $host . '/mnar_hotel', '/');

    $view_url = $base_url . '/' . ltrim($endpoint_path, '/') . '?access_key=' . urlencode($access_key);

    $pdf_path = preg_replace('/\.php$/i', '_pdf.php', $endpoint_path);
    $pdf_url = $base_url . '/' . ltrim((string)$pdf_path, '/') . '?access_key=' . urlencode($access_key);

    json_ok([
        'access_key' => $access_key,
        'view_url' => $view_url,
        'pdf_url' => $pdf_url,
        'expires_at' => $expires_at,
    ]);
} catch (Throwable $e) {
    json_fail('Server error', 500);
}