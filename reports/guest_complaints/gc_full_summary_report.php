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
:root{
  --bg:#ffffff;--paper:#ffffff;--card:#ffffff;--line:#e5e7eb;--ink:#111827;--muted:#6b7280;
  --c1:#2563eb;--c2:#7c3aed;--c3:#059669;--c4:#f59e0b;--c5:#ef4444;--c6:#06b6d4;
}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:Arial,sans-serif}
a{text-decoration:none;color:inherit}
.page{padding:26px}
.top{background:linear-gradient(180deg,#f8fafc,#fff);border:1px solid var(--line);border-radius:14px;padding:16px 18px;margin-bottom:14px}
.top .row{display:flex;justify-content:space-between;align-items:flex-end;gap:18px}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px;line-height:1.6}
.badge{display:inline-block;padding:6px 10px;border-radius:999px;border:1px solid var(--line);background:#fff;color:var(--muted);font-size:11px;margin-top:8px}
.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:#fff;border:1px solid var(--line);border-left:8px solid var(--c1);border-radius:12px;padding:14px}
.kpi:nth-child(2){border-left-color:var(--c2)}
.kpi:nth-child(3){border-left-color:var(--c4)}
.kpi:nth-child(4){border-left-color:var(--c3)}
.kpi .t{color:var(--muted);font-size:11px;margin-bottom:6px}
.kpi .v{font-size:26px;font-weight:900}
.kpi .hint{margin-top:6px;color:var(--muted);font-size:11px}
.section{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;margin-top:12px}
.section h2{font-size:13px;margin:0 0 10px;display:flex;align-items:center;gap:8px}
.dot{width:10px;height:10px;border-radius:999px;background:var(--c2)}
table{width:100%;border-collapse:collapse}
th,td{border-bottom:1px solid var(--line);padding:9px 8px;font-size:12px;vertical-align:top}
th{color:#374151;font-weight:800;text-align:start}
tr:last-child td{border-bottom:none}
.pill{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;border:1px solid var(--line);color:#374151;background:#f9fafb}
.pill.link{cursor:pointer;border-color:#93c5fd;background:#eff6ff;color:#1d4ed8;font-weight:700}
.barwrap{height:10px;background:#eef2ff;border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--c1),var(--c6));border-radius:999px}
.muted{color:var(--muted)}
.nowrap{white-space:nowrap}
@media print{body{background:#fff}.page{padding:12mm}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
CSS;
    }

    return <<<CSS
:root{
  --bg:#0b1220;--paper:#0f172a;--card:#111c36;--line:rgba(255,255,255,.10);
  --ink:#eef2ff;--muted:rgba(238,242,255,.72);
  --brand:#7c3aed;--brand2:#06b6d4;--good:#22c55e;--warn:#f59e0b;--bad:#ef4444;
}
*{box-sizing:border-box}
body{margin:0;background:linear-gradient(180deg,var(--bg),#050814);color:var(--ink);font-family:Arial,sans-serif}
a{text-decoration:none;color:inherit}
.page{padding:26px}
.top{background:linear-gradient(135deg,rgba(124,58,237,.35),rgba(6,182,212,.25));border:1px solid var(--line);
     border-radius:16px;padding:16px 18px;margin-bottom:14px;position:relative;overflow:hidden}
.top:before{content:"";position:absolute;width:480px;height:480px;border-radius:50%;
           background:radial-gradient(circle,rgba(124,58,237,.40),transparent 60%);top:-280px}
html[dir="rtl"] .top:before{right:-220px} html[dir="ltr"] .top:before{left:-220px}
.top .row{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;position:relative}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px;line-height:1.6}
.badge{display:inline-block;padding:6px 10px;border-radius:999px;border:1px solid rgba(255,255,255,.16);
       background:rgba(15,23,42,.45);color:var(--muted);font-size:11px;margin-top:8px}
.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:linear-gradient(180deg,rgba(17,28,54,.92),rgba(15,27,52,.92));border:1px solid var(--line);
     border-radius:14px;padding:14px;position:relative;overflow:hidden}
.kpi:after{content:"";position:absolute;inset:0;background:radial-gradient(circle at 20% 10%,rgba(6,182,212,.18),transparent 55%);pointer-events:none}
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
.pill{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;border:1px solid rgba(255,255,255,.14);
      color:rgba(238,242,255,.78);background:rgba(15,23,42,.40)}
.pill.link{cursor:pointer;border-color:rgba(59,130,246,.55);background:rgba(37,99,235,.18);color:#93c5fd;font-weight:700}
.barwrap{height:10px;background:rgba(255,255,255,.08);border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--brand),var(--brand2));border-radius:999px}
.muted{color:var(--muted)}
.nowrap{white-space:nowrap}
@media print{*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
CSS;
}



// نفس block system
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

    $dateFrom = $from . ' 00:00:00';
    $dateTo   = $to . ' 23:59:59';

    // ================= KPI =================
    $sqlKpi = "
      SELECT
        COUNT(*) AS total,

        ROUND(AVG(CASE WHEN reviewed_at IS NOT NULL
          THEN TIMESTAMPDIFF(MINUTE, created_at, reviewed_at) END),2) AS avg_review,

        ROUND(AVG(CASE WHEN reviewed_at IS NOT NULL AND finish_at IS NOT NULL
          THEN TIMESTAMPDIFF(MINUTE, reviewed_at, finish_at) END),2) AS avg_solve,

        ROUND(AVG(CASE WHEN finish_at IS NOT NULL
          THEN TIMESTAMPDIFF(MINUTE, created_at, finish_at) END),2) AS avg_total,

        ROUND(AVG(CASE WHEN rate IS NOT NULL THEN rate END),2) AS avg_rate,

        COUNT(rate) AS rated_count,

        ROUND(AVG(CASE WHEN finish_at IS NULL
          THEN TIMESTAMPDIFF(MINUTE, created_at, NOW()) END),2) AS avg_live

      FROM guest_complaint
      WHERE hotel_id = ?
        AND created_at BETWEEN ? AND ?
    ";

    $st = $pdo->prepare($sqlKpi);
    $st->execute([$hotel_id, $dateFrom, $dateTo]);
    $kpi = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    // ================= Departments =================
   $sqlDep = "
  SELECT d.dep_id, d.dep_name, COUNT(*) total
      FROM guest_complaint gc
      LEFT JOIN departments d ON d.dep_id = gc.dep_id
      WHERE gc.hotel_id = ?
        AND gc.created_at BETWEEN ? AND ?
      GROUP BY d.dep_id, d.dep_name
      ORDER BY total DESC
      LIMIT 10
    ";

    $st = $pdo->prepare($sqlDep);
    $st->execute([$hotel_id, $dateFrom, $dateTo]);
    $deps = $st->fetchAll(PDO::FETCH_ASSOC);

    // ================= Rate Distribution =================
    $sqlRate = "
      SELECT rate, COUNT(*) total
      FROM guest_complaint
      WHERE hotel_id = ?
        AND rate IS NOT NULL
        AND created_at BETWEEN ? AND ?
      GROUP BY rate
      ORDER BY rate DESC
    ";

    $st = $pdo->prepare($sqlRate);
    $st->execute([$hotel_id, $dateFrom, $dateTo]);
    $rates = $st->fetchAll(PDO::FETCH_ASSOC);

    // ================= Status =================
    $sqlStatus = "
      SELECT
        SUM(CASE WHEN reviewer IS NULL AND finish_at IS NULL THEN 1 ELSE 0 END) AS open_count,
        SUM(CASE WHEN reviewer IS NOT NULL AND finish_at IS NULL THEN 1 ELSE 0 END) AS solving_count,
        SUM(CASE WHEN finish_at IS NOT NULL THEN 1 ELSE 0 END) AS finished_count
      FROM guest_complaint
      WHERE hotel_id = ?
        AND created_at BETWEEN ? AND ?
    ";

    $st = $pdo->prepare($sqlStatus);
    $st->execute([$hotel_id, $dateFrom, $dateTo]);
    $status = $st->fetch(PDO::FETCH_ASSOC);

    $statusRows = [
        ['label' => ($lang==='en'?'Open':'مفتوحة'), 'total'=>$status['open_count'] ?? 0],
        ['label' => ($lang==='en'?'Under Solving':'تحت المعالجة'), 'total'=>$status['solving_count'] ?? 0],
        ['label' => ($lang==='en'?'Finished':'منتهية'), 'total'=>$status['finished_count'] ?? 0],
    ];

    $max = 1;
    foreach ([$deps,$rates,$statusRows] as $arr){
        foreach($arr as $x){
            $max = max($max,(int)$x['total']);
        }
    }

    $title = ($lang==='en')
        ? 'Guest Complaints — Executive Summary'
        : 'شكاوى النزلاء — الملخص التنفيذي';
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

<!-- HEADER -->
<div class="top">
  <div class="row">
    <div>
      <div class="h1"><?= h($title) ?></div>
      <div class="sub">
        <div><?= h($from) ?> → <?= h($to) ?></div>
      </div>
      <div class="badge"><?= date('Y-m-d H:i') ?></div>
    </div>

    <div style="text-align:end">
      <img src="/mnar_hotel/assets/logo/mnar.png" style="height:80px">
    </div>
  </div>
</div>

<!-- KPI -->
<div class="grid">

  <div class="kpi"><div class="t">Total</div><div class="v"><?= (int)$kpi['total'] ?></div></div>

  <div class="kpi"><div class="t">Avg Review (min)</div><div class="v"><?= $kpi['avg_review'] ?? '-' ?></div></div>

  <div class="kpi"><div class="t">Avg Solve (min)</div><div class="v"><?= $kpi['avg_solve'] ?? '-' ?></div></div>

  <div class="kpi"><div class="t">Avg Total (min)</div><div class="v"><?= $kpi['avg_total'] ?? '-' ?></div></div>

  <div class="kpi"><div class="t">Avg Rate ⭐</div><div class="v"><?= $kpi['avg_rate'] ?? '-' ?></div></div>

  <div class="kpi"><div class="t">Rated</div><div class="v"><?= (int)$kpi['rated_count'] ?></div></div>

  <div class="kpi"><div class="t">Live Time</div><div class="v"><?= $kpi['avg_live'] ?? '-' ?></div></div>

</div>

<?php
echo '<div class="section">';
echo '<h2><span class="dot"></span>' . h(($lang==='en'?'Departments':'الأقسام')) . '</h2>';

echo '<table><thead><tr>
<th>'.h($lang==='en'?'Department':'القسم').'</th>
<th>'.h($lang==='en'?'Total':'الإجمالي').'</th>
<th>'.h($lang==='en'?'Chart':'الرسم').'</th>
</tr></thead><tbody>';

foreach ($deps as $r) {

    $depLink = '/mnar_hotel/reports/guest_complaints/create_linked_gc_dep_access.php'
        . '?source_access_key=' . urlencode($report_access['access_key'])
        . '&dep_id=' . (int)$r['dep_id']
        . '&redirect=1';

    $t = (int)$r['total'];
    $w = (int)round(($t / max(1, $max)) * 100);

    echo '<tr>';

    echo '<td>
        <a href="'.h($depLink).'">
            <span class="pill link">'.h($r['dep_name']).'</span>
        </a>
    </td>';

    echo '<td><span class="pill">'.$t.'</span></td>';

    echo '<td>
        <div class="barwrap">
            <div class="bar" style="width:'.$w.'%"></div>
        </div>
    </td>';

    echo '</tr>';
}

echo '</tbody></table></div>';

foreach($rates as &$r){
    $r['label'] = $r['rate'].' ⭐';
}
block(($lang==='en'?'Rate Distribution':'توزيع التقييم'), $rates, $max, 'label', 'total', $lang);

block(($lang==='en'?'Status':'الحالة'), $statusRows, $max, 'label', 'total', $lang);
?>

</div>
</body>
</html>

<?php
} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}