<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ================= ACCESS ================= */
$access = report_access_require($pdo);
$payload = $access['payload'];

$instr_id = (int)$payload['instr_d_id'];
$theme = $payload['theme'] ?? 'print';
$lang  = $payload['lang'] ?? 'en';
$dir   = $lang==='en'?'ltr':'rtl';

/* ================= MAIN DATA ================= */
$stmt = $pdo->prepare("
SELECT
df.content,
df.notes,
df.created_at,
df.target_dep_id,
h.hotel_name,
d.dep_name,
u.full_name AS created_by_name
FROM instructions_for_departments df
LEFT JOIN hotels h ON h.hotel_id = df.hotel_id
LEFT JOIN departments d ON d.dep_id = df.target_dep_id
LEFT JOIN users u ON u.user_id = df.created_by
WHERE df.instr_d_id = ?
AND df.is_archived = 0
LIMIT 1
");
$stmt->execute([$instr_id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

/* ================= USERS ================= */
$stmt = $pdo->prepare("
SELECT
u.full_name,
p.position_name,
a.ack_type
FROM users_departments ud
INNER JOIN users u 
    ON u.user_id = ud.user_id
    AND u.is_active = 1

LEFT JOIN positions p 
    ON p.position_id = ud.position_id

LEFT JOIN acknowledgements a
    ON a.user_id = u.user_id
    AND a.entity_id = :instr_id
    AND a.entity_type='DEPARTMENT_INSTRUCTION'
    AND a.ack_type='AGREED'

WHERE ud.dep_id = :dep_id
AND ud.hotel_id = :hotel_id

ORDER BY p.position_id ASC, u.full_name ASC
");

$stmt->execute([
':instr_id'=>$instr_id,
':dep_id'=>$data['target_dep_id'],
':hotel_id'=>$access['hotel_id']
]);

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ================= COUNTERS ================= */
$agreed = 0;
$not_agreed = 0;

foreach($users as $u){
    if($u['ack_type'] === 'AGREED'){
        $agreed++;
    } else {
        $not_agreed++;
    }
}

/* ================= CSS ================= */
function cssTheme($theme){

$bg = $theme==='print'?'#fff':'#0b1220';
$text = $theme==='print'?'#000':'#eef2ff';
$card = $theme==='print'?'#fff':'#111c36';
$border = $theme==='print'?'#ddd':'rgba(255,255,255,.1)';
$sub = $theme==='print'?'#555':'#aaa';

return <<<CSS
body{margin:0;font-family:Arial;background:$bg;color:$text}
.page{padding:26px}

.top{
background:linear-gradient(135deg,rgba(124,58,237,.35),rgba(6,182,212,.25));
border-radius:16px;padding:16px;margin-bottom:14px
}

.h1{font-size:22px;font-weight:900}
.sub{font-size:12px;color:$sub}

.grid{
display:grid;
grid-template-columns:repeat(2,1fr);
gap:12px;
margin:12px 0
}

.kpi{
background:$card;
padding:14px;
border-radius:12px;
border:1px solid $border
}

.kpi .t{font-size:11px;color:$sub}
.kpi .v{font-size:22px;font-weight:900}

.section{
background:$card;
border-radius:12px;
padding:14px;
border:1px solid $border;
margin-bottom:12px
}

table{width:100%;border-collapse:collapse}
th,td{padding:10px;border-bottom:1px solid $border;font-size:12px}

td.center, th.center{text-align:center}

html[dir="rtl"] td:first-child,
html[dir="rtl"] th:first-child{text-align:right}

html[dir="ltr"] td:first-child,
html[dir="ltr"] th:first-child{text-align:left}

.ok{color:#22c55e;font-weight:bold}
.no{color:#ef4444;font-weight:bold}
CSS;
}
?>

<!doctype html>
<html dir="<?= $dir ?>">
<head>
<meta charset="utf-8">
<title>Instruction Details</title>
<style><?= cssTheme($theme) ?></style>
</head>

<body>
<div class="page">

<!-- HEADER -->
<div class="top">
<div style="display:flex;justify-content:space-between">

<div>
<div class="h1">
<?= $lang==='en'?'Instruction Details Report':'تقرير تفاصيل التعليمة' ?>
</div>
<div class="sub"><?= h($data['hotel_name']) ?> - <?= h($data['dep_name']) ?></div>
<div class="sub"><?= h($data['created_by_name']) ?> | <?= h($data['created_at']) ?></div>
</div>

<div>
<img src="/mnar_hotel/assets/logo/mnar.png" style="height:70px">
</div>

</div>
</div>

<!-- INSTRUCTION CONTENT -->
<div class="section">
<h3><?= $lang==='en'?'Instruction Content':'محتوى التعليمة' ?></h3>
<p><?= h($data['content']) ?></p>
</div>

<!-- KPI -->
<div class="grid">
<div class="kpi">
<div class="t"><?= $lang==='en'?'Acknowledged':'تم الإقرار' ?></div>
<div class="v ok"><?= $agreed ?></div>
</div>

<div class="kpi">
<div class="t"><?= $lang==='en'?'Not Acknowledged':'لم يتم الإقرار' ?></div>
<div class="v no"><?= $not_agreed ?></div>
</div>
</div>

<!-- TABLE -->
<div class="section">

<h3><?= $lang==='en'?'Employees':'الموظفين' ?></h3>

<table>
<thead>
<tr>
<th><?= $lang==='en'?'Employee':'الموظف' ?></th>
<th class="center"><?= $lang==='en'?'Status':'الحالة' ?></th>
</tr>
</thead>

<tbody>

<?php foreach($users as $u): ?>
<tr>

<td>
<?= h($u['full_name']) ?>
<span style="color:#888;font-size:11px">
(<?= h($u['position_name']) ?>)
</span>
</td>

<td class="center">
<?php if($u['ack_type']==='AGREED'): ?>
<span class="ok">✔</span>
<?php else: ?>
<span class="no">✖</span>
<?php endif; ?>
</td>

</tr>
<?php endforeach; ?>

</tbody>
</table>

</div>

</div>
</body>
</html>