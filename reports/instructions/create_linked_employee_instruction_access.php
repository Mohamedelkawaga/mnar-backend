<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';

function _s($v): string {
    return trim((string)($v ?? ''));
}

function _fail($msg, $code=400){
    json_fail($msg, $code);
    exit;
}

function _redirect($url){
    header("Location: $url", true, 302);
    exit;
}

try {

    $source_access_key = _s($_GET['source_access_key'] ?? '');
    $employee_id = (int)($_GET['employee_id'] ?? 0);

    if ($source_access_key === '') {
        _fail('Missing source_access_key');
    }

    if ($employee_id <= 0) {
        _fail('Invalid employee_id');
    }

    /* ================= GET SOURCE TOKEN ================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM report_access_tokens
        WHERE access_key = :k
        LIMIT 1
    ");
    $stmt->execute([':k'=>$source_access_key]);
    $source = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$source) {
        _fail('Invalid source access key', 401);
    }

    if ((int)$source['is_active'] !== 1) {
        _fail('Inactive access key', 401);
    }

    if (strtotime($source['expires_at']) < time()) {
        _fail('Expired access key', 401);
    }

    $payload = json_decode($source['payload_json'], true);
    if (!is_array($payload)) {
        _fail('Invalid payload', 500);
    }

    $hotel_id = (int)$source['hotel_id'];
    $user_id  = (int)$source['user_id'];
    $role     = _s($source['role']);
    $dep_id   = (int)$source['dep_id'];

    /* ================= GET EMPLOYEE ================= */
    $stmtE = $pdo->prepare("
        SELECT user_id, full_name
        FROM users
        WHERE user_id = :id
        LIMIT 1
    ");
    $stmtE->execute([':id'=>$employee_id]);
    $emp = $stmtE->fetch(PDO::FETCH_ASSOC);

    if (!$emp) {
        _fail('Employee not found', 404);
    }

    /* ================= NEW TOKEN ================= */
    $access_key = 'RPT_' . bin2hex(random_bytes(24));
    $expires = date('Y-m-d H:i:s', time() + 900);

    $endpoint = 'reports/instructions/instructions_employee_details_report.php';

    $newPayload = [
        'report_name' => 'instructions_employee_details',
        'section' => 'instructions',
        'endpoint_path' => $endpoint,
        'from' => $payload['from'] ?? '',
        'to' => $payload['to'] ?? '',
        'lang' => $payload['lang'] ?? 'en',
        'theme' => $payload['theme'] ?? 'dark',
        'employee_id' => $employee_id,
        'employee_name' => $emp['full_name'],
        'source_access_key' => $source_access_key
    ];

    $stmtI = $pdo->prepare("
        INSERT INTO report_access_tokens (
            access_key, report_id, report_name, section,
            endpoint_path, user_id, hotel_id, role, dep_id,
            payload_json, expires_at, is_active, created_at
        ) VALUES (
            :k, 0, :rn, :sec,
            :ep, :uid, :hid, :role, :dep,
            :payload, :exp, 1, NOW()
        )
    ");

    $stmtI->execute([
        ':k'=>$access_key,
        ':rn'=>'instructions_employee_details',
        ':sec'=>'instructions',
        ':ep'=>$endpoint,
        ':uid'=>$user_id,
        ':hid'=>$hotel_id,
        ':role'=>$role,
        ':dep'=>$dep_id ?: null,
        ':payload'=>json_encode($newPayload, JSON_UNESCAPED_UNICODE),
        ':exp'=>$expires
    ]);

    /* ================= BUILD URL ================= */
    $base = "http://".$_SERVER['HTTP_HOST']."/mnar_hotel";
    $url = $base . "/" . $endpoint . "?access_key=" . urlencode($access_key);

    if (($_GET['redirect'] ?? '') === '1') {
        _redirect($url);
    }

    json_ok(['url'=>$url]);

} catch(Throwable $e){
    json_fail($e->getMessage(),500);
}