<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

ini_set('display_errors', '0');

/**
 * Small helpers (match project style).
 */
function strv(mixed $v): string {
  return trim((string)($v ?? ''));
}

function read_json_body(): array {
  static $cached = null;
  if ($cached !== null) return $cached;

  $raw = file_get_contents('php://input');
  if (!is_string($raw) || trim($raw) === '') {
    $cached = [];
    return $cached;
  }
  $data = json_decode($raw, true);
  $cached = is_array($data) ? $data : [];
  return $cached;
}

function input_param(string $key) {
  if (isset($_GET[$key])) return $_GET[$key];
  if (isset($_POST[$key])) return $_POST[$key];
  $json = read_json_body();
  return $json[$key] ?? null;
}

try {
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    json_fail('Method not allowed');
  }

  // Identity from token only (company standard)
  $user_id  = (int)($auth_user['user_id'] ?? 0);
  $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

  if ($user_id <= 0 || $hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
  }

  $req_id = (int)input_param('req_id');
  $lang = strtolower(strv(input_param('lang'))) ?: 'en';
  if ($lang !== 'ar' && $lang !== 'en') $lang = 'en';

  if ($req_id <= 0) {
    http_response_code(400);
    json_fail('Missing req_id');
  }

  // ===== Hotel name =====
  $stmt = $pdo->prepare("
    SELECT hotel_name
    FROM hotels
    WHERE hotel_id = ?
    LIMIT 1
  ");
  $stmt->execute([$hotel_id]);
  $hotel = $stmt->fetch(PDO::FETCH_ASSOC);
  $hotel_name = (string)($hotel['hotel_name'] ?? '');

  // ===== Request details (Guest Request) =====
  // Notes:
  // - Send at = gr.created_at
  // - Reason is chosen by :lang with AR fallback
  $stmt = $pdo->prepare("
    SELECT
      gr.req_id,
      gr.hotel_id,
      gr.dep_id,
      gr.room_id,
      gr.request_type,
      gr.reason_id,
      gr.details,
      gr.status,
      gr.final_status,
      gr.created_by,
      gr.created_at,
      gr.finished_by,
      gr.finished_at,
      gr.sla_minutes,

      u.full_name AS created_by_name,

      IFNULL(p.position_name,'') AS created_by_position,
      IFNULL(d_creator.dep_name,'') AS created_by_department,

      IFNULL(d_to.dep_name,'') AS send_to_department,

      r.room_no,
      IFNULL(rt.type_name,'') AS room_type,
      IFNULL(ra.area_name,'') AS room_area,

      rs.reason_group,
      rs.reason_name_en,
      rs.reason_name_ar,

      CASE
        WHEN :lang = 'ar' AND rs.reason_name_ar IS NOT NULL AND rs.reason_name_ar <> '' THEN rs.reason_name_ar
        ELSE rs.reason_name_en
      END AS reason_name
    FROM guest_requests gr
    LEFT JOIN users u ON u.user_id = gr.created_by

    LEFT JOIN users_departments ud
      ON ud.user_id = u.user_id
      AND ud.hotel_id = :hotel_id
      AND ud.is_primary = 1
    LEFT JOIN departments d_creator ON d_creator.dep_id = ud.dep_id
    LEFT JOIN positions p ON p.position_id = ud.position_id

    LEFT JOIN departments d_to ON d_to.dep_id = gr.dep_id

    LEFT JOIN rooms r ON r.room_id = gr.room_id
    LEFT JOIN room_types rt ON rt.type_id = r.type_id
    LEFT JOIN room_areas ra
      ON ra.area_id = r.area_id
      AND (ra.hotel_id IS NULL OR ra.hotel_id = :hotel_id)

    LEFT JOIN reasons rs ON rs.reason_id = gr.reason_id

    WHERE gr.req_id = :req_id AND gr.hotel_id = :hotel_id
    LIMIT 1
  ");
  $stmt->execute([
    ':req_id' => $req_id,
    ':hotel_id' => $hotel_id,
    ':lang' => $lang,
  ]);
  $row = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$row) {
    http_response_code(404);
    json_fail('Request not found');
  }

  $request = [
    'hotel_name' => $hotel_name,

    'req_id' => (int)$row['req_id'],
    'hotel_id' => (int)$row['hotel_id'],
    'dep_id' => (int)$row['dep_id'],
    'room_id' => (int)$row['room_id'],

    'request_type' => (string)($row['request_type'] ?? ''),
    'status' => (string)($row['status'] ?? ''),
    'final_status' => $row['final_status'] !== null ? (string)$row['final_status'] : null,

    'details' => $row['details'] !== null ? (string)$row['details'] : '',

    'sla_minutes' => (int)($row['sla_minutes'] ?? 0),

    'created_at' => (string)($row['created_at'] ?? ''), // Send at
    'finished_at' => $row['finished_at'] !== null ? (string)$row['finished_at'] : null,

    'created_by' => (int)($row['created_by'] ?? 0),
    'created_by_name' => (string)($row['created_by_name'] ?? ''),
    'created_by_position' => (string)($row['created_by_position'] ?? ''),
    'created_by_department' => (string)($row['created_by_department'] ?? ''),

    'send_to_department' => (string)($row['send_to_department'] ?? ''),

    'room_no' => (string)($row['room_no'] ?? ''),
    'room_type' => (string)($row['room_type'] ?? ''),
    'room_area' => (string)($row['room_area'] ?? ''),

    'reason_id' => (int)($row['reason_id'] ?? 0),
    'reason_group' => (string)($row['reason_group'] ?? ''),
    'reason_name' => (string)($row['reason_name'] ?? ''),
  ];

  // ===== Events (comments timeline) =====
  // - entity_type = 'GUEST_REQUEST'
  // - entity_id = req_id
  // - comment text fallback to preset_key
  $stmt = $pdo->prepare("
    SELECT
      c.comment_id,
      c.entity_type,
      c.entity_id,
      c.user_id,
      c.preset_key,
      c.comment_text,
      c.created_at,

      u.full_name AS user_name,

      IFNULL(p.position_name,'') AS user_position,
      IFNULL(d.dep_name,'') AS user_department,

      COALESCE(NULLIF(TRIM(c.comment_text), ''), NULLIF(TRIM(c.preset_key), ''), '-') AS event_text
    FROM comments c
    LEFT JOIN users u ON u.user_id = c.user_id

    LEFT JOIN users_departments ud
      ON ud.user_id = u.user_id
      AND ud.hotel_id = :hotel_id
      AND ud.is_primary = 1
    LEFT JOIN departments d ON d.dep_id = ud.dep_id
    LEFT JOIN positions p ON p.position_id = ud.position_id

    WHERE
      c.entity_type = 'GUEST_REQUEST'
      AND c.entity_id = :req_id
      AND c.hotel_id = :hotel_id
      AND c.is_deleted = 0
    ORDER BY c.created_at ASC, c.comment_id ASC
  ");
  $stmt->execute([
    ':req_id' => $req_id,
    ':hotel_id' => $hotel_id,
  ]);
  $events = [];
  while ($e = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $events[] = [
      'comment_id' => (int)$e['comment_id'],
      'user_id' => (int)$e['user_id'],
      'user_name' => (string)($e['user_name'] ?? ''),
      'user_position' => (string)($e['user_position'] ?? ''),
      'user_department' => (string)($e['user_department'] ?? ''),
      'event_text' => (string)($e['event_text'] ?? ''),
      'created_at' => (string)($e['created_at'] ?? ''),
    ];
  }

  json_ok([
    'request' => $request,
    'events' => $events,
    'lang' => $lang,
  ]);
} catch (Throwable $e) {
  http_response_code(500);
  json_fail('Server error', 500, [
    'error' => $e->getMessage(),
    'file' => $e->getFile(),
    'line' => $e->getLine(),
  ]);
}
require_once __DIR__ . '/../../vendor/autoload.php';

use Mpdf\Mpdf;

// ================= BUILD PDF =================

$mpdf = new Mpdf([
    'mode' => 'utf-8',
    'format' => 'A4',
    'margin_left' => 10,
    'margin_right' => 10,
    'margin_top' => 10,
    'margin_bottom' => 25,
    'default_font' => 'dejavusans'
]);

if ($lang === 'ar') {
    $mpdf->SetDirectionality('rtl');
}

$logo = __DIR__ . '/../../assets/logo/mnar.png';

$createdByLine = implode(' · ', array_filter([
    $request['created_by_name'],
    $request['created_by_position'],
    $request['created_by_department']
]));

// ================= HTML =================

$html = "
<style>
body{font-size:11px;line-height:1.6}
.k{width:110px;font-weight:bold}
.kv td{padding:3px 0}
.box{border:1px solid #000;border-radius:6px;padding:12px;margin-top:12px}
table.main{border-collapse:collapse;width:100%;margin-top:10px}
table.main th, table.main td{border:1px solid #000;padding:7px}
</style>
";

$html .= "
<table width='100%'>
<tr>
<td width='70%'>
<div style='font-size:13px;font-weight:bold;'>Hotel : {$request['hotel_name']}</div>
<div style='font-size:10px;'>Printed at : ".date('Y-m-d H:i')."</div>
</td>
<td width='30%' align='right'>
<img src='{$logo}' width='130'>
</td>
</tr>
</table>

<div style='text-align:center;font-size:17px;font-weight:bold;margin:6px 0;'>
Guest Request Details
</div>
<hr>
";

$html .= "
<table class='kv'>
<tr><td class='k'>Created by :</td><td>{$createdByLine}</td></tr>
<tr><td class='k'>Send to :</td><td>{$request['send_to_department']}</td></tr>
<tr><td class='k'>Send at :</td><td>{$request['created_at']}</td></tr>
</table>
";

$html .= "
<div class='box'>
<table class='kv'>
<tr><td class='k'>Room :</td><td>{$request['room_type']} · {$request['room_no']}</td></tr>
<tr><td class='k'>Room area :</td><td>{$request['room_area']}</td></tr>
<tr><td class='k'>State :</td><td>{$request['request_type']}</td></tr>
<tr><td class='k'>Reason :</td><td>{$request['reason_name']}</td></tr>
<tr><td class='k'>Details :</td><td>{$request['details']}</td></tr>
<tr><td class='k'>Status :</td><td>{$request['status']}</td></tr>
<tr><td class='k'>SLA :</td><td>{$request['sla_minutes']}</td></tr>
</table>
</div>
";

$html .= "<div style='margin-top:16px;font-weight:bold;'>Events</div>";

$html .= "<table class='main'>
<tr><th>User</th><th>Comment</th><th>Time</th></tr>";

foreach ($events as $e) {
    $user = implode(' · ', array_filter([
        $e['user_name'],
        $e['user_position'],
        $e['user_department']
    ]));

    $html .= "<tr>
        <td>{$user}</td>
        <td>{$e['event_text']}</td>
        <td>{$e['created_at']}</td>
    </tr>";
}

$html .= "</table>";

$mpdf->WriteHTML($html);

// FOOTER
$mpdf->SetHTMLFooter("
<table width='100%' style='font-size:9px;border-top:1px solid #000;'>
<tr>
<td align='left'>MNAR Hotel System</td>
<td align='right'>Page {PAGENO} / {nbpg}</td>
</tr>
</table>
");

// OUTPUT
$fileName = 'request_'.$req_id.'.pdf';
$mpdf->Output($fileName, 'I');
exit;