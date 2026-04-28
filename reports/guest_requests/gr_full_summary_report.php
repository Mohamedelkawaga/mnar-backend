<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function cssTheme(string $theme): string {
    if ($theme === 'print') {
        return <<<CSS
:root{--bg:#ffffff;--paper:#ffffff;--card:#ffffff;--line:#e5e7eb;--ink:#111827;--muted:#6b7280;--c1:#2563eb;--c2:#7c3aed;--c3:#059669;--c4:#f59e0b;--c5:#ef4444;--c6:#06b6d4;}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:Arial,sans-serif}
.page{padding:26px}
.top{background:linear-gradient(180deg,#f8fafc,#fff);border:1px solid var(--line);border-radius:14px;padding:16px 18px;margin-bottom:14px}
.top .row{display:flex;justify-content:space-between;align-items:flex-end;gap:18px}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px;line-height:1.6}
.badge{display:inline-block;padding:6px 10px;border-radius:999px;border:1px solid var(--line);background:#fff;color:var(--muted);font-size:11px;margin-top:8px}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:#fff;border:1px solid var(--line);border-left:8px solid var(--c1);border-radius:12px;padding:14px}
.kpi:nth-child(2){border-left-color:var(--c2)}.kpi:nth-child(3){border-left-color:var(--c3)}
.kpi .t{color:var(--muted);font-size:11px;margin-bottom:6px}.kpi .v{font-size:26px;font-weight:900}.kpi .hint{margin-top:6px;color:var(--muted);font-size:11px}
.section{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;margin-top:12px}
.section h2{font-size:13px;margin:0 0 10px;display:flex;align-items:center;gap:8px}
.dot{width:10px;height:10px;border-radius:999px;background:var(--c2)}
table{width:100%;border-collapse:collapse}
th,td{border-bottom:1px solid var(--line);padding:9px 8px;font-size:12px;vertical-align:top}
th{color:#374151;font-weight:800;text-align:start}
tr:last-child td{border-bottom:none}
.pill{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;border:1px solid var(--line);color:#374151;background:#f9fafb}
.barwrap{height:10px;background:#eef2ff;border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--c1),var(--c6));border-radius:999px}
.muted{color:var(--muted)}
@media print{body{background:#fff}.page{padding:12mm}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
CSS;
    }

    return <<<CSS
:root{--bg:#0b1220;--paper:#0f172a;--card:#111c36;--line:rgba(255,255,255,.10);--ink:#eef2ff;--muted:rgba(238,242,255,.72);--brand:#7c3aed;--brand2:#06b6d4;}
*{box-sizing:border-box}
body{margin:0;background:linear-gradient(180deg,var(--bg),#050814);color:var(--ink);font-family:Arial,sans-serif}
.page{padding:26px}
.top{background:linear-gradient(135deg,rgba(124,58,237,.35),rgba(6,182,212,.25));border:1px solid var(--line);border-radius:16px;padding:16px 18px;margin-bottom:14px;position:relative;overflow:hidden}
.top:before{content:"";position:absolute;width:480px;height:480px;border-radius:50%;background:radial-gradient(circle,rgba(124,58,237,.40),transparent 60%);top:-280px}
html[dir="rtl"] .top:before{right:-220px} html[dir="ltr"] .top:before{left:-220px}
.top .row{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;position:relative}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px;line-height:1.6}
.badge{display:inline-block;padding:6px 10px;border-radius:999px;border:1px solid rgba(255,255,255,.16);background:rgba(15,23,42,.45);color:var(--muted);font-size:11px;margin-top:8px}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:linear-gradient(180deg,rgba(17,28,54,.92),rgba(15,27,52,.92));border:1px solid var(--line);border-radius:14px;padding:14px}
.kpi .t{color:var(--muted);font-size:11px;margin-bottom:6px}
.kpi .v{font-size:26px;font-weight:900}
.kpi .hint{margin-top:6px;color:rgba(238,242,255,.55);font-size:11px}
.section{background:rgba(17,28,54,.70);border:1px solid var(--line);border-radius:16px;padding:14px;margin-top:12px}
.section h2{font-size:13px;margin:0 0 10px;display:flex;align-items:center;gap:8px}
.dot{width:10px;height:10px;border-radius:999px;background:linear-gradient(180deg,var(--brand),var(--brand2))}
table{width:100%;border-collapse:collapse}
th,td{border-bottom:1px solid rgba(255,255,255,.10);padding:9px 8px;font-size:12px;vertical-align:top}
th{color:rgba(238,242,255,.78);font-weight:800;text-align:start}
tr:last-child td{border-bottom:none}
.pill{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;border:1px solid rgba(255,255,255,.14);color:rgba(238,242,255,.78);background:rgba(15,23,42,.40)}
.barwrap{height:10px;background:rgba(255,255,255,.08);border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--brand),var(--brand2));border-radius:999px}
.muted{color:var(--muted)}
@media print{*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
CSS;
}

function getHotelName(PDO $pdo, int $hotel_id, string $lang): string {
    $fallback = "Hotel #$hotel_id";
    $queries = [
        "SELECT hotel_name_ar AS ar, hotel_name_en AS en FROM hotels WHERE hotel_id = :hid LIMIT 1",
        "SELECT name_ar AS ar, name_en AS en FROM hotels WHERE hotel_id = :hid LIMIT 1",
        "SELECT hotel_name AS ar, hotel_name AS en FROM hotels WHERE hotel_id = :hid LIMIT 1",
        "SELECT name AS ar, name AS en FROM hotels WHERE hotel_id = :hid LIMIT 1",
    ];
    foreach ($queries as $q) {
        try {
            $st = $pdo->prepare($q);
            $st->execute([':hid' => $hotel_id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $v = trim((string)(($lang==='en') ? ($row['en'] ?? '') : ($row['ar'] ?? '')));
                if ($v !== '') return $v;
            }
        } catch (Throwable $e) {}
    }
    return $fallback;
}

function block(string $title, array $rows, int $max, string $labelKey, string $totalKey, string $lang): void {
    $itemLabel  = ($lang === 'en') ? 'Item' : 'العنصر';
    $totalLabel = ($lang === 'en') ? 'Total' : 'الإجمالي';
    $chartLabel = ($lang === 'en') ? 'Chart' : 'الرسم';
    $noData     = ($lang === 'en') ? 'No data' : 'لا توجد بيانات';

    echo '<div class="section">';
    echo '<h2><span class="dot"></span>' . h($title) . '</h2>';
    echo '<table><thead><tr><th style="width:260px">' . h($itemLabel) . '</th><th style="width:90px">' . h($totalLabel) . '</th><th>' . h($chartLabel) . '</th></tr></thead><tbody>';

    foreach ($rows as $r) {
        $t = (int)$r[$totalKey];
        $w = (int)round(($t / max(1, $max)) * 100);
        echo '<tr>';
        echo '<td><span class="pill">' . h($r[$labelKey]) . '</span></td>';
        echo '<td><span class="pill">' . $t . '</span></td>';
        echo '<td><div class="barwrap"><div class="bar" style="width:' . $w . '%"></div></div></td>';
        echo '</tr>';
    }

    if (count($rows) === 0) {
        echo '<tr><td colspan="3" class="muted">' . h($noData) . '</td></tr>';
    }

    echo '</tbody></table></div>';
}

try {
    $report_access = report_access_require($pdo);
    $payload = is_array($report_access['payload'] ?? null) ? $report_access['payload'] : [];

    $hotel_id = (int)($report_access['hotel_id'] ?? 0);
    $user_id  = (int)($report_access['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $from = trim((string)($payload['from'] ?? ''));
    $to   = trim((string)($payload['to'] ?? ''));
    if ($from === '' || $to === '') {
        json_fail('from and to are required', 400);
    }

    $theme = ((string)($payload['theme'] ?? '') === 'print') ? 'print' : 'dark';
    $lang  = ((string)($payload['lang'] ?? '') === 'en') ? 'en' : 'ar';
    $dir   = ($lang === 'en') ? 'ltr' : 'rtl';

    $hotelName = getHotelName($pdo, $hotel_id, $lang);

    $kpiSql = "
      SELECT
        COUNT(*) AS total_requests,
        SUM(CASE WHEN finished_at IS NOT NULL THEN 1 ELSE 0 END) AS done_count,
        SUM(CASE WHEN finished_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, created_at, finished_at) > COALESCE(sla_minutes,30) THEN 1 ELSE 0 END) AS late_done,
        SUM(CASE WHEN finished_at IS NULL AND TIMESTAMPDIFF(MINUTE, created_at, NOW()) > COALESCE(sla_minutes,30) THEN 1 ELSE 0 END) AS overdue_open,
        ROUND(AVG(CASE WHEN finished_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, created_at, finished_at) END), 2) AS avg_minutes
      FROM guest_requests
      WHERE hotel_id = ?
        AND created_at BETWEEN ? AND ?
    ";
    $stK = $pdo->prepare($kpiSql);
    $stK->execute([$hotel_id, $from . ' 00:00:00', $to . ' 23:59:59']);
    $kpi = $stK->fetch(PDO::FETCH_ASSOC) ?: [];

    $roomsSql = "
      SELECT r.room_no, COUNT(*) total
      FROM guest_requests gr
      JOIN rooms r ON r.room_id = gr.room_id
      WHERE gr.hotel_id = ? AND gr.created_at BETWEEN ? AND ?
      GROUP BY r.room_id, r.room_no
      ORDER BY total DESC
      LIMIT 8
    ";
    $stR = $pdo->prepare($roomsSql);
    $stR->execute([$hotel_id, $from . ' 00:00:00', $to . ' 23:59:59']);
    $topRooms = $stR->fetchAll(PDO::FETCH_ASSOC);

    $depsSql = "
      SELECT d.dep_name, COUNT(*) total
      FROM guest_requests gr
      JOIN departments d ON d.dep_id = gr.dep_id
      WHERE gr.hotel_id = ? AND gr.created_at BETWEEN ? AND ?
      GROUP BY d.dep_id, d.dep_name
      ORDER BY total DESC
      LIMIT 8
    ";
    $stD = $pdo->prepare($depsSql);
    $stD->execute([$hotel_id, $from . ' 00:00:00', $to . ' 23:59:59']);
    $topDeps = $stD->fetchAll(PDO::FETCH_ASSOC);

    $reasSql = "
      SELECT
        CASE
          WHEN :lang = 'ar' THEN COALESCE(NULLIF(TRIM(r.reason_name_ar), ''), NULLIF(TRIM(r.reason_name_en), ''), 'غير محدد')
          ELSE COALESCE(NULLIF(TRIM(r.reason_name_en), ''), NULLIF(TRIM(r.reason_name_ar), ''), 'N/A')
        END AS reason_name,
        COUNT(*) total
      FROM guest_requests gr
      LEFT JOIN reasons r ON r.reason_id = gr.reason_id
      WHERE gr.hotel_id = :hotel_id
        AND gr.created_at BETWEEN :from_dt AND :to_dt
      GROUP BY gr.reason_id, reason_name
      ORDER BY total DESC
      LIMIT 8
    ";
    $stRe = $pdo->prepare($reasSql);
    $stRe->execute([
        ':lang'     => $lang,
        ':hotel_id' => $hotel_id,
        ':from_dt'  => $from . ' 00:00:00',
        ':to_dt'    => $to . ' 23:59:59',
    ]);
    $topReasons = $stRe->fetchAll(PDO::FETCH_ASSOC);

    $max = 1;
    foreach ([$topRooms, $topDeps, $topReasons] as $arr) {
        foreach ($arr as $x) {
            $max = max($max, (int)$x['total']);
        }
    }

    $title = ($lang === 'en') ? 'Guest Requests — Executive Summary' : 'طلبات النزلاء — الملخص التنفيذي';
?>
<!doctype html>
<html lang="<?= h($lang) ?>" dir="<?= h($dir) ?>">
<head>
  <meta charset="utf-8">
  <title><?= h($title) ?></title>
  <style><?= cssTheme($theme) ?></style>
</head>
<body>
<div class="page">

  <div class="top">
    <div class="row">
      <div>
        <div class="h1"><?= h($title) ?></div>
        <div class="sub">
          <div><b><?= h(($lang === 'en') ? 'Hotel' : 'الفندق') ?>:</b> <?= h($hotelName) ?></div>
          <div><b><?= h(($lang === 'en') ? 'Range' : 'الفترة') ?>:</b> <?= h($from) ?> → <?= h($to) ?></div>
        </div>
        <div class="badge"><?= h(($lang === 'en') ? 'Generated' : 'تاريخ الإنشاء') ?>: <?= h(date('Y-m-d H:i')) ?> • <?= h(($theme === 'print') ? 'PRINT' : 'DARK') ?></div>
      </div>

      <div class="sub" style="text-align:end;display:flex;flex-direction:column;align-items:flex-end;gap:6px">
        <img src="/mnar_hotel/assets/logo/mnar.png?v=2" alt="MNAR System Logo" style="height:80px;max-width:200px;object-fit:contain"/>
        <div class="pill"><?= h(($lang === 'en') ? 'Summary + Details' : 'ملخص + تفاصيل') ?></div>
      </div>
    </div>
  </div>

  <div class="grid">
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Total Requests' : 'إجمالي الطلبات') ?></div>
      <div class="v"><?= (int)($kpi['total_requests'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'In selected range' : 'خلال الفترة') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Overdue Open' : 'متأخر مفتوح') ?></div>
      <div class="v"><?= (int)($kpi['overdue_open'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Exceeded SLA' : 'تجاوز SLA') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Avg Minutes' : 'متوسط الدقائق') ?></div>
      <?php $avg = $kpi['avg_minutes'] ?? null; $avgTxt = ($avg === null || $avg === '') ? '—' : (string)$avg; ?>
      <div class="v"><?= h($avgTxt) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Done only' : 'للمنتهي فقط') ?></div>
    </div>
  </div>

  <?php
    block(($lang === 'en' ? 'Top Rooms' : 'أكثر الغرف'), $topRooms, $max, 'room_no', 'total', $lang);
    block(($lang === 'en' ? 'Top Departments' : 'أكثر الأقسام'), $topDeps, $max, 'dep_name', 'total', $lang);
    block(($lang === 'en' ? 'Top Reasons' : 'أكثر الأسباب'), $topReasons, $max, 'reason_name', 'total', $lang);
  ?>

</div>
</body>
</html>
<?php
} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}