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

/* ================= MAIN ================= */
try{

$access = report_access_require($pdo);
$payload = $access['payload'] ?? [];

$hotel_id = (int)$access['hotel_id'];
$dep_id   = (int)($payload['dep_id'] ?? 0);

if($dep_id<=0){ json_fail('dep_id required',400); }

$from = $payload['from'];
$to   = $payload['to'];

$stmt = $pdo->prepare("
SELECT
COUNT(*) total,
SUM(status='DONE') done,
SUM(status='PENDING') pending,
SUM(status='LATE') late,
SUM(status='CANCELED') canceled,
ROUND(AVG(TIMESTAMPDIFF(MINUTE,created_at,finished_at)),1) avg_time
FROM guest_requests
WHERE hotel_id=? AND dep_id=? AND created_at BETWEEN ? AND ?
");

$stmt->execute([
$hotel_id,$dep_id,
"$from 00:00:00","$to 23:59:59"
]);

$d = $stmt->fetch(PDO::FETCH_ASSOC);

/* ================= CALC ================= */
$total = (int)$d['total'];
$done  = (int)$d['done'];
$pending = (int)$d['pending'];
$late  = (int)$d['late'];
$canceled = (int)$d['canceled'];

function p($v,$t){ return $t>0 ? round(($v/$t)*100) : 0; }

?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style><?= cssTheme('dark') ?></style>
</head>

<body>

<!-- HEADER -->
<div class="top">
<div style="display:flex;justify-content:space-between">

<div>
<h2>Handover Dashboard</h2>
<div><?= $from ?> → <?= $to ?></div>
</div>

<img src="/mnar_hotel/assets/logo/mnar.png" style="height:70px">

</div>
</div>

<!-- KPIs -->
<div class="grid">
<div class="card"><div>Total</div><div class="v"><?= $total ?></div></div>
<div class="card"><div>Done</div><div class="v good"><?= $done ?></div></div>
<div class="card"><div>Pending</div><div class="v warn"><?= $pending ?></div></div>
<div class="card"><div>Late</div><div class="v bad"><?= $late ?></div></div>
</div>

<!-- DISTRIBUTION -->
<div class="section">
<h3>Distribution</h3>

<div>Done <?= p($done,$total) ?>%</div>
<div class="barwrap"><div class="bar" style="width:<?= p($done,$total) ?>%"></div></div>

<div>Pending <?= p($pending,$total) ?>%</div>
<div class="barwrap"><div class="bar" style="width:<?= p($pending,$total) ?>%"></div></div>

<div>Late <?= p($late,$total) ?>%</div>
<div class="barwrap"><div class="bar" style="width:<?= p($late,$total) ?>%"></div></div>

<div>Canceled <?= p($canceled,$total) ?>%</div>
<div class="barwrap"><div class="bar" style="width:<?= p($canceled,$total) ?>%"></div></div>

</div>

<!-- ANALYSIS -->
<div class="section">
<h3>Performance</h3>

<div>Avg Time: <?= $d['avg_time'] ?? '-' ?> min</div>

<?php
$score = $late>0 ? 'bad' : ($pending>0 ? 'warn' : 'good');
?>

<div class="<?= $score ?>">
Status: <?= strtoupper($score) ?>
</div>

</div>

</body>
</html>

<?php
}catch(Throwable $e){
json_fail($e->getMessage(),200);
}