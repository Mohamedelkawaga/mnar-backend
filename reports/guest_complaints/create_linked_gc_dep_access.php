<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';

function _s($v): string { return trim((string)($v ?? '')); }

try {
    $source_access_key = _s($_GET['source_access_key'] ?? '');
    $dep_id = (int)($_GET['dep_id'] ?? 0);

    if ($source_access_key === '' || $dep_id <= 0) {
        json_fail('Missing data', 400);
    }

    $stmt = $pdo->prepare("SELECT * FROM report_access_tokens WHERE access_key = ?");
    $stmt->execute([$source_access_key]);
    $source = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$source) json_fail('Invalid source', 401);

    $payload = json_decode($source['payload_json'], true);

    $stmtDep = $pdo->prepare("SELECT dep_name FROM departments WHERE dep_id = ?");
    $stmtDep->execute([$dep_id]);
    $dep = $stmtDep->fetch(PDO::FETCH_ASSOC);

    if (!$dep) json_fail('Department not found', 404);

    $access_key = 'RPT_' . bin2hex(random_bytes(24));

    $newPayload = [
        'from' => $payload['from'],
        'to' => $payload['to'],
        'lang' => $payload['lang'],
        'theme' => $payload['theme'],
        'dep_id' => $dep_id,
        'dep_name' => $dep['dep_name']
    ];

    $stmt = $pdo->prepare("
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

$stmt->execute([
    ':access_key' => $access_key,
    ':report_name' => 'gc_dep_drilldown',
    ':section' => 'guest_complaints',
    ':endpoint_path' => 'reports/guest_complaints/gc_dep_complaints_drilldown_report.php',
    ':user_id' => $source['user_id'],
    ':hotel_id' => $source['hotel_id'],
    ':role' => $source['role'],
    ':dep_id' => $dep_id,
    ':payload_json' => json_encode($newPayload, JSON_UNESCAPED_UNICODE),
    ':expires_at' => date('Y-m-d H:i:s', time() + 900),
]);

    $url = "/mnar_hotel/reports/guest_complaints/gc_dep_complaints_drilldown_report.php?access_key=$access_key";

    if (isset($_GET['redirect'])) {
        header("Location: $url");
        exit;
    }

    json_ok(['url' => $url]);

} catch (Throwable $e) {
    json_fail($e->getMessage(), 500);
}