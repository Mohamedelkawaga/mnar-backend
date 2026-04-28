<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ================= ACCESS ================= */
$access = report_access_require($pdo);
$payload = is_array($access['payload'] ?? null) ? $access['payload'] : [];

$hotel_id = (int)$access['hotel_id'];
$dep_id   = (int)$access['dep_id'];

$employee_id   = (int)($payload['employee_id'] ?? 0);
$employee_name = $payload['employee_name'] ?? '';

$theme = in_array(($payload['theme'] ?? ''), ['dark','print']) 
    ? $payload['theme'] 
    : 'print';
$lang  = ($payload['lang'] ?? '') === 'en' ? 'en' : 'ar';
$dir   = $lang === 'en' ? 'ltr' : 'rtl';

$from = $payload['from'] ?? '';
$to   = $payload['to'] ?? '';

/* ================= CSS ================= */
function cssTheme(string $theme): string {

$bg      = $theme === 'print' ? '#ffffff' : '#0b1220';
$text    = $theme === 'print' ? '#000000' : '#eef2ff';
$card    = $theme === 'print' ? '#ffffff' : '#111c36';
$border  = $theme === 'print' ? '#ddd'     : 'rgba(255,255,255,.08)';
$subtext = $theme === 'print' ? '#555'     : '#aaa';
$barbg   = $theme === 'print' ? '#ddd'     : '#222';

return <<<CSS

body{
margin:0;
font-family:Arial;
background:$bg;
color:$text;
}

.page{padding:26px}

.top{
background:linear-gradient(135deg,rgba(124,58,237,.35),rgba(6,182,212,.25));
border-radius:16px;
padding:16px;
margin-bottom:14px
}

.h1{font-size:20px;font-weight:800}
.sub{font-size:12px;color:$subtext}

.grid{
display:grid;
grid-template-columns:repeat(4,1fr);
gap:12px;
margin:12px 0
}

.kpi{
background:$card;
padding:14px;
border-radius:12px;
border:1px solid $border
}

.kpi .t{font-size:11px;color:$subtext}
.kpi .v{font-size:26px;font-weight:900}

.section{
background:$card;
border-radius:12px;
padding:14px;
border:1px solid $border
}

table{
width:100%;
border-collapse:collapse
}

th,td{
padding:10px;
font-size:12px;
border-bottom:1px solid $border
}

/* alignment ثابت */
td.num, th.num { text-align:center }
td.perc, th.perc { text-align:right }

html[dir="rtl"] td:first-child,
html[dir="rtl"] th:first-child { text-align:right }

html[dir="ltr"] td:first-child,
html[dir="ltr"] th:first-child { text-align:left }

/* elements */
.pill{
padding:3px 8px;
border-radius:999px;
background:rgba(124,58,237,.15);
cursor:pointer
}

.barwrap{
height:10px;
background:$barbg;
border-radius:999px
}

.bar{
height:100%;
background:linear-gradient(90deg,#7c3aed,#06b6d4)
}

CSS;
}
/* ================= DATA ================= */

// total instructions
$total_instructions = $pdo->query("
SELECT COUNT(*) 
FROM instructions_for_departments 
WHERE hotel_id=$hotel_id 
AND target_dep_id=$dep_id 
AND is_archived=0
")->fetchColumn();

// total users
$total_users = $pdo->query("
SELECT COUNT(*) 
FROM users_departments 
WHERE hotel_id=$hotel_id 
AND dep_id=$dep_id
")->fetchColumn();

// employee acknowledgements
$stmt = $pdo->prepare("
SELECT COUNT(*) 
FROM acknowledgements
WHERE user_id=:u
AND entity_type='DEPARTMENT_INSTRUCTION'
AND ack_type='AGREED'
");
$stmt->execute([':u'=>$employee_id]);
$employee_ack = (int)$stmt->fetchColumn();

// FIX values
$employee_ack = min($employee_ack, $total_instructions);
$not_ack = max(0, $total_instructions - $employee_ack);

$percent = $total_instructions > 0
? min(100, round(($employee_ack / $total_instructions) * 100))
: 0;

/* ================= INSTRUCTIONS ================= */
$stmt = $pdo->prepare("
SELECT 
i.instr_d_id,
i.content,
COUNT(a.ack_id) total_ack,
SUM(a.user_id = :uid) employee_ack
FROM instructions_for_departments i
LEFT JOIN acknowledgements a 
ON a.entity_id = i.instr_d_id
AND a.entity_type='DEPARTMENT_INSTRUCTION'
AND a.ack_type='AGREED'
WHERE i.target_dep_id=:dep 
AND i.hotel_id=:hotel
AND i.is_archived = 0
GROUP BY i.instr_d_id
");
$stmt->execute([
':uid'=>$employee_id,
':dep'=>$dep_id,
':hotel'=>$hotel_id
]);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!doctype html>
<html lang="<?= h($lang) ?>" dir="<?= h($dir) ?>">
<head>
<meta charset="utf-8">
<title>Employee</title>
<style><?= cssTheme($theme) ?></style>
</head>

<body>
<div class="page">

<!-- HEADER -->
<div class="top">
<div style="display:flex;justify-content:space-between">

<div>
<div class="h1"><?= $lang==='en'?'Employee Details':'تفاصيل الموظف' ?></div>
<div class="sub"><?= h($employee_name) ?></div>
<div class="sub"><?= h($from) ?> → <?= h($to) ?></div>
</div>

<div>
<img src="/mnar_hotel/assets/logo/mnar.png?v=2" style="height:70px">
</div>

</div>
</div>

<!-- KPI -->
<div class="grid">
<div class="kpi"><div class="t"><?= $lang==='en'?'Instructions':'التعليمات' ?></div><div class="v"><?= $total_instructions ?></div></div>
<div class="kpi"><div class="t"><?= $lang==='en'?'Acknowledged':'تم الإقرار' ?></div><div class="v"><?= $employee_ack ?></div></div>
<div class="kpi"><div class="t"><?= $lang==='en'?'Not Acknowledged':'لم يتم' ?></div><div class="v"><?= $not_ack ?></div></div>
<div class="kpi"><div class="t"><?= $lang==='en'?'Percentage':'النسبة' ?></div><div class="v"><?= $percent ?>%</div></div>
</div>

<!-- TABLE -->
<div class="section">
<h2><?= $lang==='en'?'Instructions':'التعليمات' ?></h2>

<table>
<thead>
<tr>
<th><?= $lang==='en'?'Instruction':'التعليمة' ?></th>
<th class="num"><?= $lang==='en'?'Status':'الحالة' ?></th>
<th class="perc"><?= $lang==='en'?'Progress':'النسبة العامة' ?></th>
</tr>
</thead>

<tbody>

<?php foreach($rows as $r):

// نسبة الموظفين الموافقين على التعليمة
$p = $total_users > 0 
? min(100, ($r['total_ack']/$total_users)*100)
: 0;

?>

<tr onclick="window.location.href='create_linked_instruction_access.php?source_access_key=<?= $access['access_key'] ?>&instr_d_id=<?= $r['instr_d_id'] ?>&redirect=1'" style="cursor:pointer">

<td>
<span class="pill"><?= h($r['content']) ?></span>
</td>

<td class="num">
<?= $r['employee_ack'] 
? ($lang==='en'?'AGREED':'تم') 
: ($lang==='en'?'NOT AGREED':'لم يتم') ?>
</td>

<td class="perc">
<div class="barwrap">
<div class="bar" style="width:<?= $p ?>%"></div>
</div>
</td>

</tr>

<?php endforeach; ?>

</tbody>
</table>

</div>

</div>
</body>
</html>