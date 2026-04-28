<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';

function _s($v){ return trim((string)$v); }

$source_key = _s($_GET['source_access_key'] ?? '');
$instr_id   = (int)($_GET['instr_d_id'] ?? 0);

if(!$source_key || !$instr_id){
    die('Invalid params');
}

/* ================= GET SOURCE ================= */
$stmt = $pdo->prepare("SELECT * FROM report_access_tokens WHERE access_key=? LIMIT 1");
$stmt->execute([$source_key]);
$src = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$src){
    die('Invalid source');
}

$payload = json_decode($src['payload_json'], true);

/* ================= NEW TOKEN ================= */
$new_key = 'RPT_' . bin2hex(random_bytes(24));
$expires = date('Y-m-d H:i:s', time()+900);

$newPayload = [
    'report_name' => 'instruction_details',
    'instr_d_id'  => $instr_id,
    'theme'       => $payload['theme'] ?? 'print',
    'lang'        => $payload['lang'] ?? 'en',
    'from'        => $payload['from'] ?? '',
    'to'          => $payload['to'] ?? ''
];

$stmt = $pdo->prepare("
INSERT INTO report_access_tokens (
access_key, report_id, report_name, section, endpoint_path,
user_id, hotel_id, role, dep_id,
payload_json, expires_at, is_active, created_at
) VALUES (
:k, :rid, :rn, :sec, :ep,
:uid, :hid, :role, :dep,
:payload, :exp, 1, NOW()
)");
$stmt->execute([
':k'=>$new_key,
':rid'=>0, // ✅ مهم جداً
':rn'=>'instruction_details',
':sec'=>'instructions',
':ep'=>'reports/instructions/instruction_details_report.php',
':uid'=>$src['user_id'],
':hid'=>$src['hotel_id'],
':role'=>$src['role'],
':dep'=>$src['dep_id'],
':payload'=>json_encode($newPayload),
':exp'=>$expires
]);
$url = "/mnar_hotel/reports/instructions/instruction_details_report.php?access_key=$new_key";

header("Location: $url");
exit;