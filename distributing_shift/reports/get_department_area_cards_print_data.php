<?php

declare(strict_types=1);

// ❌ لا نستخدم auth_required هنا
require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use Mpdf\Mpdf;

// ✅ تحديد النوع (view / pdf)
$type = strtolower($_GET['type'] ?? 'pdf');

// ✅ جلب البيانات من access_key
$ctx = report_access_require($pdo);

function strv($v): string {
    return trim((string)($v ?? ''));
}

try {

    // ================= CONTEXT =================
    $hotel_id     = (int)$ctx['hotel_id'];
    $auth_user_id = (int)$ctx['user_id'];
    $dep_id       = (int)$ctx['dep_id'];
    $lang         = strtolower(strv($ctx['payload']['lang'] ?? 'en'));

    if (!in_array($lang, ['ar', 'en'])) {
        $lang = 'en';
    }

    if ($hotel_id <= 0 || $auth_user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    if ($dep_id <= 0) {
        json_fail('Invalid dep_id', 400);
    }

    // ================= USER =================
    $stmt = $pdo->prepare("
        SELECT role, is_active, full_name
        FROM users
        WHERE user_id = :uid AND hotel_id = :hid
        LIMIT 1
    ");
    $stmt->execute([':uid' => $auth_user_id, ':hid' => $hotel_id]);
    $me = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$me || (int)$me['is_active'] !== 1) {
        json_fail('User not active', 403);
    }

    if (!in_array(strtoupper($me['role']), ['MANAGER', 'GM'])) {
        json_fail('Forbidden', 403);
    }

    // ================= DEPARTMENT =================
    $stmt = $pdo->prepare("
        SELECT d.dep_name
        FROM users_departments ud
        LEFT JOIN departments d ON d.dep_id = ud.dep_id
        WHERE ud.user_id = :uid AND ud.hotel_id = :hid AND ud.dep_id = :dep
        LIMIT 1
    ");
    $stmt->execute([
        ':uid' => $auth_user_id,
        ':hid' => $hotel_id,
        ':dep' => $dep_id
    ]);
    $myDep = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$myDep) {
        json_fail('Not assigned to this department', 403);
    }

    // ================= HOTEL =================
    $stmt = $pdo->prepare("SELECT hotel_name FROM hotels WHERE hotel_id = ?");
    $stmt->execute([$hotel_id]);
    $hotel_name = strv($stmt->fetchColumn());

    // ================= AREAS =================
    $stmt = $pdo->prepare("
        SELECT area_id, area_name, sort_order
        FROM room_areas
        WHERE hotel_id = :hid
          AND dep_id = :dep
          AND is_active = 1
        ORDER BY sort_order ASC, area_name ASC
    ");
    $stmt->execute([':hid' => $hotel_id, ':dep' => $dep_id]);
    $areas_raw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $area_ids = array_column($areas_raw, 'area_id');
    $assignments_map = [];

    if (!empty($area_ids)) {
        $in = implode(',', array_fill(0, count($area_ids), '?'));

        $stmt = $pdo->prepare("
            SELECT
                ta.entity_id AS area_id,
                u.full_name,
                p.position_name
            FROM assignments ta
            INNER JOIN users u
                ON u.user_id = ta.assigned_to
               AND u.hotel_id = ta.hotel_id
               AND u.is_active = 1
            LEFT JOIN users_departments ud
                ON ud.user_id = u.user_id
               AND ud.hotel_id = u.hotel_id
               AND ud.dep_id = ?
            LEFT JOIN positions p
                ON p.position_id = ud.position_id
            WHERE ta.hotel_id = ?
              AND ta.entity_type = 'DISTRIBUTING_SHIFT'
              AND ta.completed_at IS NULL
              AND ta.entity_id IN ($in)
            ORDER BY ta.entity_id ASC, ud.position_id ASC, u.full_name ASC
        ");

        $stmt->execute(array_merge([$dep_id, $hotel_id], $area_ids));

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $label = strv($row['full_name']);
            if (!empty($row['position_name'])) {
                $label .= ' - ' . $row['position_name'];
            }
            $assignments_map[$row['area_id']][] = $label;
        }
    }

    // ================= VIEW MODE =================
    if ($type === 'view') {
        header('Content-Type: text/html; charset=utf-8');

        echo "<h2>Department Areas Distribution</h2>";
        echo "<table border='1' cellpadding='6' width='100%'>";
        echo "<tr><th>Area</th><th>Assigned To</th></tr>";

        foreach ($areas_raw as $area) {
            $assigned = isset($assignments_map[$area['area_id']])
                ? implode('<br>', $assignments_map[$area['area_id']])
                : '-';

            echo "<tr>
                <td>{$area['area_name']}</td>
                <td>{$assigned}</td>
            </tr>";
        }

        echo "</table>";
        exit;
    }

    // ================= PDF MODE =================
    header('Content-Type: application/pdf');

    $mpdf = new Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'margin_top' => 65,
        'margin_bottom' => 30,
        'fontDir' => [__DIR__ . '/../../assets/fonts'],
        'fontdata' => [
            'cairo' => [
                'R' => 'Cairo-Regular.ttf',
                'B' => 'Cairo-Bold.ttf',
            ]
        ],
        'default_font' => 'cairo'
    ]);

    if ($lang === 'ar') {
        $mpdf->SetDirectionality('rtl');
    }

    $logoPath = __DIR__ . '/../../assets/logo/mnar.png';

    // HEADER
    $header = "
    <div>
        <div style='float:left;width:70%'>
            <div><b>Hotel :</b> {$hotel_name}</div>
            <div><b>Department :</b> {$myDep['dep_name']}</div>
            <div>Printed at : ".date('Y-m-d H:i')."</div>
            <div>Printed by : {$me['full_name']}</div>
        </div>
        <div style='float:right;width:30%;text-align:right'>
            <img src='{$logoPath}' width='170'>
        </div>
        <div style='clear:both'></div>
        <div style='text-align:center;font-size:18px;font-weight:bold'>
            Department Areas Distribution
        </div>
        <hr>
    </div>
    ";

    $mpdf->SetHTMLHeader($header);

    // TABLE
    $html = "<table border='1' width='100%' cellpadding='6'>
    <tr><th>Area</th><th>Assigned To</th></tr>";

    foreach ($areas_raw as $area) {
        $assigned = isset($assignments_map[$area['area_id']])
            ? implode('<br>', $assignments_map[$area['area_id']])
            : '-';

        $html .= "<tr>
            <td>{$area['area_name']}</td>
            <td>{$assigned}</td>
        </tr>";
    }

    $html .= "</table>";

    // FOOTER
    $footer = '
    <div style="font-size:9px; width:100%;">
        <div style="float:left;">MNAR Hotel System</div>
        <div style="float:right;">{PAGENO} / {nbpg}</div>
        <div style="clear:both;"></div>
    </div>
    ';

    $mpdf->SetHTMLFooter($footer);

    // OUTPUT
    $mpdf->WriteHTML($html);

    $fileName = 'department_areas_' . time() . '.pdf';
    $mpdf->Output($fileName, \Mpdf\Output\Destination::INLINE);

    exit;

} catch (Throwable $e) {
    json_fail('Server error', $e->getMessage());
}