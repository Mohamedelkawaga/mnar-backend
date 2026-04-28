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

    // ================= AUTH =================
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    // ================= INPUT =================
    $data  = json_decode(file_get_contents('php://input'), true) ?: [];
    $complaint_id = (int)($data['complaint_id'] ?? 0);
    $lang = strtolower(strv($data['lang'] ?? 'en'));

    if (!in_array($lang, ['ar', 'en'])) $lang = 'en';

    if ($complaint_id <= 0) {
        json_fail('Invalid complaint_id');
    }

    // ================= HOTEL =================
    $stmt = $pdo->prepare("SELECT hotel_name FROM hotels WHERE hotel_id = ?");
    $stmt->execute([$hotel_id]);
    $hotel_name = strv($stmt->fetchColumn());

    // ================= USER =================
    $stmt = $pdo->prepare("SELECT full_name FROM users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $printed_by = strv($stmt->fetchColumn());

    // ================= COMPLAINT =================
    $stmt = $pdo->prepare("
        SELECT
            gc.*,

            cu.full_name AS created_by_name,
            IFNULL(cp.position_name, '') AS created_by_position,
            IFNULL(cd_creator.dep_name, '') AS created_by_department,

            IFNULL(d_to.dep_name, '') AS department_name,

            IFNULL(r.room_no, '') AS room_no,
            IFNULL(rt.type_name, '') AS room_type,

            IFNULL(ru.full_name, '') AS reviewer_name,
            IFNULL(rp.position_name, '') AS reviewer_position,
            IFNULL(d_rev.dep_name, '') AS reviewer_department,

            IFNULL(fu.full_name, '') AS finish_by_name,
            IFNULL(fp.position_name, '') AS finish_by_position,
            IFNULL(d_fin.dep_name, '') AS finish_by_department

        FROM guest_complaint gc

        LEFT JOIN users cu ON cu.user_id = gc.created_by

        LEFT JOIN users_departments cud
            ON cud.user_id = gc.created_by
           AND cud.hotel_id = gc.hotel_id
           AND cud.is_primary = 1

        LEFT JOIN positions cp ON cp.position_id = cud.position_id
        LEFT JOIN departments cd_creator ON cd_creator.dep_id = cud.dep_id

        LEFT JOIN departments d_to ON d_to.dep_id = gc.dep_id

        LEFT JOIN rooms r ON r.room_id = gc.room_id
        LEFT JOIN room_types rt ON rt.type_id = r.type_id

        LEFT JOIN users ru ON ru.user_id = gc.reviewer

        LEFT JOIN users_departments rud
            ON rud.user_id = gc.reviewer
           AND rud.hotel_id = gc.hotel_id
           AND rud.is_primary = 1

        LEFT JOIN positions rp ON rp.position_id = rud.position_id
        LEFT JOIN departments d_rev ON d_rev.dep_id = rud.dep_id

        LEFT JOIN users fu ON fu.user_id = gc.finish_by

        LEFT JOIN users_departments fud
            ON fud.user_id = gc.finish_by
           AND fud.hotel_id = gc.hotel_id
           AND fud.is_primary = 1

        LEFT JOIN positions fp ON fp.position_id = fud.position_id
        LEFT JOIN departments d_fin ON d_fin.dep_id = fud.dep_id

        WHERE gc.complaint_id = ? AND gc.hotel_id = ?
        LIMIT 1
    ");

    $stmt->execute([$complaint_id, $hotel_id]);
    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {
        json_fail('Complaint not found', 404);
    }

    // ================= EVENTS =================
    $stmt = $pdo->prepare("
        SELECT
            u.full_name AS user_name,
            IFNULL(p.position_name, '') AS user_position,
            IFNULL(d.dep_name, '') AS user_department,
            COALESCE(NULLIF(c.comment_text,''), '-') AS event_text,
            c.created_at
        FROM comments c
        LEFT JOIN users u ON u.user_id = c.user_id
        LEFT JOIN users_departments ud ON ud.user_id = u.user_id AND ud.is_primary = 1
        LEFT JOIN positions p ON p.position_id = ud.position_id
        LEFT JOIN departments d ON d.dep_id = ud.dep_id
        WHERE c.entity_type='GUEST_COMPLAINT'
          AND c.entity_id=?
          AND c.hotel_id=?
          AND c.is_deleted=0
        ORDER BY c.created_at ASC
    ");

    $stmt->execute([$complaint_id, $hotel_id]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ================= LINES =================
    $createdByLine = implode(' · ', array_filter([
        $complaint['created_by_name'],
        $complaint['created_by_position'],
        $complaint['created_by_department']
    ]));

    $reviewerLine = implode(' · ', array_filter([
        $complaint['reviewer_name'],
        $complaint['reviewer_position'],
        $complaint['reviewer_department']
    ]));

    $finishByLine = implode(' · ', array_filter([
        $complaint['finish_by_name'],
        $complaint['finish_by_position'],
        $complaint['finish_by_department']
    ]));

    // ================= MPDF =================
    $mpdf = new Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'margin_left' => 10,
        'margin_right' => 10,
        'margin_top' => 10,
        'margin_bottom' => 25,
        'fontDir' => [__DIR__ . '/../../assets/fonts'],
        'fontdata' => [
            'cairo' => [
                'R' => 'Cairo-Regular.ttf',
                'B' => 'Cairo-Bold.ttf',
            ]
        ],
        'default_font' => 'cairo',
        'default_font_size' => 11
    ]);

    if ($lang === 'ar') {
        $mpdf->SetDirectionality('rtl');
    }

    $logo = __DIR__ . '/../../assets/logo/mnar.png';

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
            <div style='font-size:13px;font-weight:bold;'>Hotel : {$hotel_name}</div>
            <div style='font-size:10px;'>Printed at : ".date('Y-m-d H:i')."</div>
            <div style='font-size:10px;'>Printed by : {$printed_by}</div>
        </td>
        <td width='30%' align='right'>
            <img src='{$logo}' width='130'>
        </td>
    </tr>
    </table>

    <div style='text-align:center;font-size:17px;font-weight:bold;margin:6px 0;'>Guest Complaint Details</div>
    <hr>
    ";

    // BASIC
    $html .= "
    <table class='kv'>
    <tr><td class='k'>Created by :</td><td>{$createdByLine}</td></tr>
    <tr><td class='k'>Department :</td><td>{$complaint['department_name']}</td></tr>
    <tr><td class='k'>Created at :</td><td>{$complaint['created_at']}</td></tr>
    </table>
    ";

    // BOX
    $html .= "
    <div class='box'>
    <table class='kv'>
    <tr><td class='k'>Room :</td><td>{$complaint['room_type']} · {$complaint['room_no']}</td></tr>
    <tr><td class='k'>State :</td><td>{$complaint['state']}</td></tr>
    <tr><td class='k'>Details :</td><td>{$complaint['details']}</td></tr>
    <tr><td class='k'>Reviewer :</td><td>{$reviewerLine}</td></tr>
    <tr><td class='k'>Reviewed at :</td><td>{$complaint['reviewed_at']}</td></tr>
    <tr><td class='k'>Helper comment :</td><td>{$complaint['helper_comment']}</td></tr>
    <tr><td class='k'>Finished by :</td><td>{$finishByLine}</td></tr>
    <tr><td class='k'>Finished at :</td><td>{$complaint['finish_at']}</td></tr>
    <tr><td class='k'>Finish details :</td><td>{$complaint['finish_details']}</td></tr>
    </table>
    </div>
    ";

    // EVENTS
    $html .= "<div style='margin-top:16px;font-weight:bold;font-size:13px;'>Events</div>";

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
$fileName = 'complaint_'.$complaint_id.'.pdf';

//
$mpdf->Output($fileName, \Mpdf\Output\Destination::INLINE);

exit;

} catch (Throwable $e) {
    json_fail('Server error', $e->getMessage());
}