<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use Mpdf\Mpdf;

function strv($v): string {
    return trim((string)($v ?? ''));
}

try {

    // ================= INPUT =================
    $data  = json_decode(file_get_contents('php://input'), true) ?: [];
    $req_id = (int)($data['req_id'] ?? 0);
    $lang = strtolower(strv($data['lang'] ?? 'en'));

    if ($req_id <= 0) {
        json_fail('Invalid req_id');
    }

    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    // ================= FETCH DATA =================
    require_once __DIR__ . '/get_guestrequest_details.php';

    // ================= MPDF =================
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

    // HEADER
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

    // BASIC
    $html .= "
    <table class='kv'>
        <tr><td class='k'>Created by :</td><td>{$createdByLine}</td></tr>
        <tr><td class='k'>Send to :</td><td>{$request['send_to_department']}</td></tr>
        <tr><td class='k'>Send at :</td><td>{$request['created_at']}</td></tr>
    </table>
    ";

    // BOX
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

    // EVENTS
    $html .= "<div style='margin-top:16px;font-weight:bold;'>Events</div>";

    $html .= "<table class='main'>
        <tr>
            <th>User</th>
            <th>Comment</th>
            <th>Time</th>
        </tr>";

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

    // ================= SAVE =================
    $dir = __DIR__ . '/../../uploads/';
    if (!is_dir($dir)) mkdir($dir, 0777, true);

    $file = 'request_'.time().'.pdf';
    $path = $dir.$file;

    $mpdf->Output($path, \Mpdf\Output\Destination::FILE);

    $url = "http://localhost/mnar_hotel/uploads/".$file;

    json_ok(['pdf_url'=>$url]);

} catch (Throwable $e) {
    json_fail('Server error', $e->getMessage());
}