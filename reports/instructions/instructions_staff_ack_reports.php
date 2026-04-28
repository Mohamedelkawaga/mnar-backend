<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ================= EXACT CSS FROM SYSTEM ================= */
function cssTheme(string $theme): string {
    if ($theme === 'print') {
        return <<<CSS
:root{
--bg:#fff;--line:#e5e7eb;--ink:#111827;--muted:#6b7280;
--c1:#2563eb;--c2:#7c3aed;--c3:#059669;--c6:#06b6d4;
}
body{margin:0;background:#fff;color:var(--ink);font-family:Arial,sans-serif}
.page{padding:26px}
.top{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px 18px;margin-bottom:14px}
.top .row{display:flex;justify-content:space-between;align-items:flex-end}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px}
.badge{padding:6px 10px;border-radius:999px;border:1px solid var(--line);font-size:11px;margin-top:8px}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px}
.kpi .t{font-size:11px;color:var(--muted)}
.kpi .v{font-size:26px;font-weight:900}
.section{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;margin-top:12px}
.section h2{font-size:13px;margin:0 0 10px}
table{width:100%;border-collapse:collapse}
th,td{padding:9px 8px;font-size:12px;border-bottom:1px solid var(--line)}
th{font-weight:800;text-align:start}
.pill{padding:3px 8px;border-radius:999px;border:1px solid var(--line);background:#f9fafb}
.barwrap{height:10px;background:#eef2ff;border-radius:999px}
.bar{height:100%;background:linear-gradient(90deg,var(--c1),var(--c6))}
.score.good{color:#059669}.score.warn{color:#b45309}.score.bad{color:#b91c1c}
CSS;
    }

    return <<<CSS
:root{
--bg:#0b1220;--line:rgba(255,255,255,.10);
--ink:#eef2ff;--muted:rgba(238,242,255,.72);
--brand:#7c3aed;--brand2:#06b6d4;--good:#22c55e;--warn:#f59e0b;--bad:#ef4444;
}
body{margin:0;background:linear-gradient(180deg,var(--bg),#050814);color:var(--ink);font-family:Arial,sans-serif}
.page{padding:26px}
.top{background:linear-gradient(135deg,rgba(124,58,237,.35),rgba(6,182,212,.25));
border:1px solid var(--line);border-radius:16px;padding:16px 18px;margin-bottom:14px}
.top .row{display:flex;justify-content:space-between;align-items:flex-end}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px}
.badge{padding:6px 10px;border-radius:999px;border:1px solid rgba(255,255,255,.16);font-size:11px;margin-top:8px}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:rgba(17,28,54,.9);border:1px solid var(--line);border-radius:14px;padding:14px}
.kpi .t{font-size:11px;color:var(--muted)}
.kpi .v{font-size:26px;font-weight:900}
.section{background:rgba(17,28,54,.7);border:1px solid var(--line);border-radius:16px;padding:14px;margin-top:12px}
.section h2{font-size:13px;margin:0 0 10px}
table{width:100%;border-collapse:collapse}
th,td{padding:9px 8px;font-size:12px;border-bottom:1px solid rgba(255,255,255,.10)}
th{font-weight:800;text-align:start}
.pill{padding:3px 8px;border-radius:999px;border:1px solid rgba(255,255,255,.14);background:rgba(15,23,42,.40)}
.barwrap{height:10px;background:rgba(255,255,255,.08);border-radius:999px}
.bar{height:100%;background:linear-gradient(90deg,var(--brand),var(--brand2))}
.score.good{color:var(--good)}.score.warn{color:var(--warn)}.score.bad{color:var(--bad)}
CSS;
}

/* ================= ACCESS ================= */
$access = report_access_require($pdo);
$payload = is_array($access['payload'] ?? null) ? $access['payload'] : [];

$hotel_id = (int)$access['hotel_id'];
$dep_id   = (int)$access['dep_id'];

$theme = ($payload['theme'] ?? '') === 'print' ? 'print' : 'dark';
$lang  = ($payload['lang'] ?? '') === 'en' ? 'en' : 'ar';
$dir   = $lang === 'en' ? 'ltr' : 'rtl';

$from = $payload['from'] ?? '';
$to   = $payload['to'] ?? '';

/* hotel */
$stmt = $pdo->prepare("SELECT hotel_name FROM hotels WHERE hotel_id=?");
$stmt->execute([$hotel_id]);
$hotel_name = $stmt->fetchColumn();

/* data */
$total_instructions = $pdo->query("
SELECT COUNT(*) FROM instructions_for_departments 
WHERE hotel_id=$hotel_id AND target_dep_id=$dep_id AND is_archived=0
")->fetchColumn();

$total_users = $pdo->query("
SELECT COUNT(*) FROM users_departments 
WHERE hotel_id=$hotel_id AND dep_id=$dep_id
")->fetchColumn();

$stmt = $pdo->query("
SELECT u.user_id,u.full_name,COUNT(a.ack_id) ack_count
FROM users u
JOIN users_departments ud ON ud.user_id=u.user_id
LEFT JOIN acknowledgements a ON a.user_id=u.user_id
AND a.entity_type='DEPARTMENT_INSTRUCTION'
AND a.ack_type='AGREED'
WHERE ud.dep_id=$dep_id AND ud.hotel_id=$hotel_id
GROUP BY u.user_id
");

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total_ack = array_sum(array_column($rows,'ack_count'));
$engagement = ($total_users*$total_instructions)>0 ? round($total_ack/($total_users*$total_instructions)*100):0;

?>

<!doctype html>
<html lang="<?= h($lang) ?>" dir="<?= h($dir) ?>">
<head>
<meta charset="utf-8">
<title>Instructions</title>
<style><?= cssTheme($theme) ?></style>
</head>

<body>
<div class="page">

<div class="top">
<div class="row">

<div>
<div class="h1"><?= h('Instructions Staff Acknowledgement') ?></div>

<div class="sub">
<div><b><?= $lang==='en'?'Hotel':'الفندق' ?>:</b> <?= h($hotel_name) ?></div>
<div><b><?= $lang==='en'?'Range':'الفترة' ?>:</b> <?= h($from) ?> → <?= h($to) ?></div>
</div>

<div class="badge">
<?= $lang==='en'?'Generated':'تاريخ الإنشاء' ?>:
<?= date('Y-m-d H:i') ?> • <?= strtoupper($theme) ?>
</div>
</div>

<div style="text-align:end">
<img src="/mnar_hotel/assets/logo/mnar.png?v=2" style="height:80px">
<div class="pill"><?= $lang==='en'?'Department Report':'تقرير القسم' ?></div>
</div>

</div>
</div>

<div class="grid">
<div class="kpi"><div class="t"><?= $lang==='en'?'Instructions':'التعليمات' ?></div><div class="v"><?= $total_instructions ?></div></div>
<div class="kpi"><div class="t"><?= $lang==='en'?'Employees':'الموظفين' ?></div><div class="v"><?= $total_users ?></div></div>
<div class="kpi"><div class="t"><?= $lang==='en'?'Engagement':'نسبة التفاعل' ?></div><div class="v"><?= $engagement ?>%</div></div>
</div>

<div class="section">
<h2><?= $lang==='en'?'Employees Performance':'أداء الموظفين' ?></h2>

<table>
<thead>
<tr>
<th><?= $lang==='en'?'Employee':'الموظف' ?></th>
<th><?= $lang==='en'?'Done':'تم' ?></th>
<th><?= $lang==='en'?'Progress':'التقدم' ?></th>
<th>%</th>
</tr>
</thead>

<tbody>
<?php foreach($rows as $r):
$p = $total_instructions>0?min(100,($r['ack_count']/$total_instructions)*100):0;
$class=$p>=80?'good':($p>=50?'warn':'bad');
?>

<tr onclick="window.location.href='create_linked_employee_instruction_access.php?source_access_key=<?= $access['access_key'] ?>&employee_id=<?= $r['user_id'] ?>&redirect=1'" style="cursor:pointer">

<td>
  <span class="pill"><?= h($r['full_name']) ?></span>
</td>

<td><?= $r['ack_count'] ?></td>

<td>
  <div class="barwrap">
    <div class="bar" style="width:<?= $p ?>%"></div>
  </div>
</td>

<td class="score <?= $class ?>">
  <?= round($p) ?>%
</td>

</tr>

<?php endforeach; ?>
</tbody>

</table>
</div>

</div>
</body>
</html>