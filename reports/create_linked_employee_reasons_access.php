<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';

function _s($v): string
{
    return trim((string)($v ?? ''));
}

function _json_or_fail(string $message, int $code = 400): void
{
    json_fail($message, $code);
    exit;
}

function _redirect_to(string $url): void
{
    header('Location: ' . $url, true, 302);
    exit;
}

try {
    $source_access_key = _s($_GET['source_access_key'] ?? '');
    $employee_id = (int)($_GET['employee_id'] ?? 0);

    if ($source_access_key === '') {
        _json_or_fail('Missing source_access_key', 400);
    }

    if ($employee_id <= 0) {
        _json_or_fail('Missing employee_id', 400);
    }

    $stmt = $pdo->prepare("
        SELECT
            id,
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
            is_active
        FROM report_access_tokens
        WHERE access_key = :access_key
        LIMIT 1
    ");
    $stmt->execute([':access_key' => $source_access_key]);
    $source = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$source) {
        _json_or_fail('Invalid source access key', 401);
    }

    if ((int)($source['is_active'] ?? 0) !== 1) {
        _json_or_fail('Source access key is inactive', 401);
    }

    $expires_at = (string)($source['expires_at'] ?? '');
    if ($expires_at === '' || strtotime($expires_at) === false || strtotime($expires_at) < time()) {
        _json_or_fail('Source access key expired', 401);
    }

    $payload = json_decode((string)($source['payload_json'] ?? ''), true);
    if (!is_array($payload)) {
        _json_or_fail('Invalid source payload', 500);
    }

    $hotel_id = (int)($source['hotel_id'] ?? 0);
    $user_id  = (int)($source['user_id'] ?? 0);
    $role     = _s($source['role'] ?? '');
    $dep_id   = isset($source['dep_id']) ? (int)$source['dep_id'] : 0;

    if ($hotel_id <= 0 || $user_id <= 0 || $dep_id <= 0) {
        _json_or_fail('Invalid source access context', 500);
    }

    $from = _s($payload['from'] ?? '');
    $to   = _s($payload['to'] ?? '');
    $lang = _s($payload['lang'] ?? 'en');
    $theme = _s($payload['theme'] ?? 'print');
    $orientation = _s($payload['orientation'] ?? 'portrait');

    if ($from === '' || $to === '') {
        _json_or_fail('Invalid source date range', 400);
    }

    $stmtEmp = $pdo->prepare("
        SELECT user_id, full_name
        FROM users
        WHERE user_id = :user_id
        LIMIT 1
    ");
    $stmtEmp->execute([':user_id' => $employee_id]);
    $employee = $stmtEmp->fetch(PDO::FETCH_ASSOC);

    if (!$employee) {
        _json_or_fail('Employee not found', 404);
    }

    $employee_name = _s($employee['full_name'] ?? '');
    if ($employee_name === '') {
        _json_or_fail('Employee name not found', 404);
    }

    $access_key = 'RPT_' . bin2hex(random_bytes(24));
    $expires_new = date('Y-m-d H:i:s', time() + (15 * 60));

    $target_endpoint = 'reports/guest_requests/gr_employee_executed_reasons_drilldown_report.php';
    $target_report_name = 'gr_employee_executed_reasons_drilldown';
    $target_section = 'guest_requests';

    $newPayload = [
        'report_name' => $target_report_name,
        'section' => $target_section,
        'endpoint_path' => $target_endpoint,
        'from' => $from,
        'to' => $to,
        'lang' => $lang,
        'theme' => $theme,
        'orientation' => $orientation,
        'dep_id' => $dep_id,
        'employee_id' => $employee_id,
        'employee_name' => $employee_name,
        'source_access_key' => $source_access_key,
    ];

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
            0,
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
        ':report_name' => $target_report_name,
        ':section' => $target_section,
        ':endpoint_path' => $target_endpoint,
        ':user_id' => $user_id,
        ':hotel_id' => $hotel_id,
        ':role' => $role,
        ':dep_id' => $dep_id,
        ':payload_json' => json_encode($newPayload, JSON_UNESCAPED_UNICODE),
        ':expires_at' => $expires_new,
    ]);

    $scheme = 'http';
    if (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    ) {
        $scheme = 'https';
    }

    $host = _s($_SERVER['HTTP_HOST'] ?? 'localhost');
    $baseUrl = rtrim($scheme . '://' . $host . '/mnar_hotel', '/');
    $viewUrl = $baseUrl . '/' . $target_endpoint . '?access_key=' . urlencode($access_key);

    if (isset($_GET['redirect']) && $_GET['redirect'] === '1') {
        _redirect_to($viewUrl);
    }

    json_ok([
        'access_key' => $access_key,
        'view_url' => $viewUrl,
        'expires_at' => $expires_new,
        'employee_id' => $employee_id,
        'employee_name' => $employee_name,
    ]);
} catch (Throwable $e) {
    json_fail($e->getMessage(), 500);
}