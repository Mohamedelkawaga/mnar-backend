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
.list{display:flex;flex-direction:column;gap:12px}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px}
.meta{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:10px}
.metaItem{border:1px solid var(--line);border-radius:10px;padding:8px}
.metaItem .k{font-size:11px;color:var(--muted);margin-bottom:4px}
.metaItem .v{font-size:12px;font-weight:700;word-break:break-word}
.block{margin-top:10px;padding:10px;border:1px solid var(--line);border-radius:12px;background:#fafafa}
.blockTitle{font-size:11px;color:var(--muted);margin-bottom:6px;font-weight:700}
.pill{display:inline-block;padding:4px 9px;border-radius:999px;font-size:11px;border:1px solid var(--line);background:#f9fafb}
.status-open{color:#1d4ed8;background:#eff6ff;border-color:#bfdbfe}
.status-progress{color:#b45309;background:#fffbeb;border-color:#fde68a}
.status-finished{color:#047857;background:#ecfdf5;border-color:#a7f3d0}
.muted{color:var(--muted)}
@media print{body{background:#fff}.page{padding:12mm}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
CSS;
    }

    return <<<CSS
:root{
  --bg:#0b1220;--paper:#0f172a;--card:#111c36;--line:rgba(255,255,255,.10);
  --ink:#eef2ff;--muted:rgba(238,242,255,.72);
  --brand:#7c3aed;--brand2:#06b6d4;
}
*{box-sizing:border-box}
body{margin:0;background:linear-gradient(180deg,var(--bg),#050814);color:var(--ink);font-family:Arial,sans-serif}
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
.list{display:flex;flex-direction:column;gap:12px}
.card{background:linear-gradient(180deg,rgba(17,28,54,.92),rgba(15,27,52,.92));border:1px solid var(--line);border-radius:14px;padding:14px}
.meta{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:10px}
.metaItem{border:1px solid rgba(255,255,255,.10);border-radius:10px;padding:8px;background:rgba(15,23,42,.35)}
.metaItem .k{font-size:11px;color:var(--muted);margin-bottom:4px}
.metaItem .v{font-size:12px;font-weight:700;word-break:break-word}
.block{margin-top:10px;padding:10px;border:1px solid rgba(255,255,255,.10);border-radius:12px;background:rgba(15,23,42,.32)}
.blockTitle{font-size:11px;color:var(--muted);margin-bottom:6px;font-weight:700}
.pill{display:inline-block;padding:4px 9px;border-radius:999px;font-size:11px;border:1px solid rgba(255,255,255,.14);background:rgba(15,23,42,.40)}
.status-open{color:#93c5fd;background:rgba(37,99,235,.18);border-color:rgba(59,130,246,.55)}
.status-progress{color:#fcd34d;background:rgba(245,158,11,.14);border-color:rgba(245,158,11,.45)}
.status-finished{color:#86efac;background:rgba(34,197,94,.14);border-color:rgba(34,197,94,.45)}
.muted{color:var(--muted)}
@media print{*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
CSS;
}

function complaintStatus(array $row, string $lang): array {
    $finishAt = trim((string)($row['finish_at'] ?? ''));
    $reviewer = (int)($row['reviewer'] ?? 0);

    if ($finishAt !== '') {
        return ['label'=>'Finished','class'=>'status-finished'];
    }

    if ($reviewer > 0) {
        return ['label'=>'Under Solving','class'=>'status-progress'];
    }

    return ['label'=>'Open','class'=>'status-open'];
}

function getHotelName(PDO $pdo, int $hotel_id): string {
    try {
        $st = $pdo->prepare("SELECT name FROM hotels WHERE hotel_id = ?");
        $st->execute([$hotel_id]);
        return $st->fetchColumn() ?: "Hotel #$hotel_id";
    } catch(Throwable $e){
        return "Hotel #$hotel_id";
    }
}

try {

$report_access = report_access_require($pdo);
$payload = $report_access['payload'];

$hotel_id = (int)$report_access['hotel_id'];
$user_id  = (int)$report_access['user_id'];

$dep_id  = (int)($payload['dep_id'] ?? 0);
$dep_name  = trim((string)($payload['dep_name'] ?? ''));

if ($hotel_id <= 0 || $user_id <= 0 || $dep_id <= 0) {
    json_fail('Unauthorized', 401);
}

$from = $payload['from'];
$to   = $payload['to'];

$lang  = $payload['lang'] ?? 'en';
$theme = $payload['theme'] ?? 'dark';
$dir   = $lang === 'en' ? 'ltr' : 'rtl';

$hotelName = getHotelName($pdo,$hotel_id);

$dateFrom = $from . ' 00:00:00';
$dateTo   = $to . ' 23:59:59';


// ================= SUMMARY =================
$summarySql = "
SELECT
 COUNT(*) AS total_complaints,
 SUM(CASE WHEN reviewer IS NULL AND finish_at IS NULL THEN 1 ELSE 0 END) AS open_count,
 SUM(CASE WHEN reviewer IS NOT NULL AND finish_at IS NULL THEN 1 ELSE 0 END) AS under_solving_count,
 SUM(CASE WHEN finish_at IS NOT NULL OR state='finish' THEN 1 ELSE 0 END) AS finished_count
FROM guest_complaint
WHERE hotel_id = ?
  AND dep_id = ?
  AND created_at BETWEEN ? AND ?
";

$stSummary = $pdo->prepare($summarySql);
$stSummary->execute([$hotel_id,$dep_id,$dateFrom,$dateTo]);
$summary = $stSummary->fetch(PDO::FETCH_ASSOC) ?: [];


// ================= LIST =================
$sql = "
SELECT
 gc.complaint_id,
 gc.created_at,
 gc.details,
 gc.state,
 gc.reviewer,
 gc.reviewed_at,
 gc.helper_comment,
 gc.finish_at,
 gc.finish_details,

 u_created.full_name AS created_by_name,
 u_reviewer.full_name AS reviewer_name,
 u_finish.full_name AS finish_by_name,

 d.dep_name AS department_name

FROM guest_complaint gc
LEFT JOIN users u_created ON u_created.user_id = gc.created_by
LEFT JOIN users u_reviewer ON u_reviewer.user_id = gc.reviewer
LEFT JOIN users u_finish ON u_finish.user_id = gc.finish_by
LEFT JOIN departments d ON d.dep_id = gc.dep_id

WHERE gc.hotel_id = ?
  AND gc.dep_id = ?
  AND gc.created_at BETWEEN ? AND ?

ORDER BY gc.created_at DESC, gc.complaint_id DESC
LIMIT 300
";

$st = $pdo->prepare($sql);
$st->execute([$hotel_id,$dep_id,$dateFrom,$dateTo]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$title = 'Guest Complaints — Department Details';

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
        <div><b>Hotel:</b> <?= h($hotelName) ?></div>
        <div><b>Department:</b> <?= h($dep_name) ?></div>
        <div><b>Range:</b> <?= h($from) ?> → <?= h($to) ?></div>
      </div>
      <div class="badge"><?= date('Y-m-d H:i') ?></div>
    </div>

    <div style="text-align:end">
      <img src="/mnar_hotel/assets/logo/mnar.png" style="height:80px">
    </div>
  </div>
</div>

<div class="grid">
  <div class="kpi"><div class="t">Total Complaints</div><div class="v"><?= (int)$summary['total_complaints'] ?></div></div>
  <div class="kpi"><div class="t">Open</div><div class="v"><?= (int)$summary['open_count'] ?></div></div>
  <div class="kpi"><div class="t">Under Solving</div><div class="v"><?= (int)$summary['under_solving_count'] ?></div></div>
  <div class="kpi"><div class="t">Finished</div><div class="v"><?= (int)$summary['finished_count'] ?></div></div>
</div>

<div class="section">
<h2>Complaints List</h2>

<div class="list">

<?php foreach ($rows as $r): $status = complaintStatus($r,$lang); ?>

<div class="card">

<div style="display:flex;justify-content:space-between">
<b>#<?= $r['complaint_id'] ?></b>
<span class="pill <?= $status['class'] ?>"><?= $status['label'] ?></span>
</div>

<div class="meta">

<div class="metaItem">
<div class="k">Created At</div>
<div class="v"><?= h($r['created_at']) ?></div>
</div>

<div class="metaItem">
<div class="k">Created By</div>
<div class="v"><?= h($r['created_by_name'] ?? '-') ?></div>
</div>

<div class="metaItem">
<div class="k">Department</div>
<div class="v"><?= h($r['department_name'] ?? '-') ?></div>
</div>

<div class="metaItem">
<div class="k">Reviewer</div>
<div class="v"><?= h($r['reviewer_name'] ?? '-') ?></div>
</div>

</div>

<?php if (!empty($r['details'])): ?>
<div class="block">
<div class="blockTitle">Details</div>
<div><?= nl2br(h($r['details'])) ?></div>
</div>
<?php endif; ?>

<?php if (!empty($r['helper_comment'])): ?>
<div class="block">
<div class="blockTitle">Helper Comment</div>
<div><?= nl2br(h($r['helper_comment'])) ?></div>
</div>
<?php endif; ?>
<?php if (
    !empty($r['reviewed_at']) ||
    !empty($r['finish_at']) ||
    !empty($r['finish_by_name']) ||
    !empty($r['state'])
): ?>
<div class="meta">

  <div class="metaItem">
    <div class="k">Reviewed At</div>
    <div class="v"><?= h($r['reviewed_at'] ?? '-') ?></div>
  </div>

  <div class="metaItem">
    <div class="k">Finished At</div>
    <div class="v"><?= h($r['finish_at'] ?? '-') ?></div>
  </div>

  <div class="metaItem">
    <div class="k">Finished By</div>
    <div class="v"><?= h($r['finish_by_name'] ?? '-') ?></div>
  </div>

  <div class="metaItem">
    <div class="k">State</div>
    <div class="v"><?= h($r['state'] ?? '-') ?></div>
  </div>

</div>
<?php endif; ?>
<?php if (!empty($r['finish_details'])): ?>
<div class="block">
<div class="blockTitle">Finish Details</div>
<div><?= nl2br(h($r['finish_details'])) ?></div>
</div>
<?php endif; ?>

</div>

<?php endforeach; ?>

</div>
</div>

</div>
</body>
</html>
<?php
} catch(Throwable $e){
    json_fail($e->getMessage(),200);
}