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
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:#fff;border:1px solid var(--line);border-left:8px solid var(--c1);border-radius:12px;padding:14px}
.kpi:nth-child(2){border-left-color:var(--c2)}.kpi:nth-child(3){border-left-color:var(--c3)}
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
.barwrap{height:10px;background:#eef2ff;border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--c1),var(--c6));border-radius:999px}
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
                $value = trim((string)(($lang === 'en') ? ($row['en'] ?? '') : ($row['ar'] ?? '')));
                if ($value !== '') return $value;
            }
        } catch (Throwable $e) {}
    }
    return $fallback;
}

function getDepartmentName(PDO $pdo, int $dep_id): string {
    $fallback = "Department #$dep_id";
    $queries = [
        "SELECT dep_name FROM departments WHERE dep_id = :dep_id LIMIT 1",
        "SELECT department_name FROM departments WHERE dep_id = :dep_id LIMIT 1",
        "SELECT name FROM departments WHERE dep_id = :dep_id LIMIT 1",
    ];
    foreach ($queries as $q) {
        try {
            $st = $pdo->prepare($q);
            $st->execute([':dep_id' => $dep_id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                foreach ($row as $v) {
                    $name = trim((string)$v);
                    if ($name !== '') return $name;
                }
            }
        } catch (Throwable $e) {}
    }
    return $fallback;
}

try {
    $report_access = report_access_require($pdo);
    $payload = is_array($report_access['payload'] ?? null) ? $report_access['payload'] : [];

    $hotel_id = (int)($report_access['hotel_id'] ?? 0);
    $user_id  = (int)($report_access['user_id'] ?? 0);

    $employee_id = (int)($payload['employee_id'] ?? 0);
    $dep_id      = (int)($payload['dep_id'] ?? 0);
    $employee_name = trim((string)($payload['employee_name'] ?? ''));

    if ($hotel_id <= 0 || $user_id <= 0 || $employee_id <= 0 || $dep_id <= 0) {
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

    if ($employee_name === '') {
        $stEmp = $pdo->prepare("SELECT full_name FROM users WHERE user_id = :uid LIMIT 1");
        $stEmp->execute([':uid' => $employee_id]);
        $employee_name = trim((string)($stEmp->fetchColumn() ?: ''));
    }
    if ($employee_name === '') {
        $employee_name = "User #$employee_id";
    }

    $hotelName = getHotelName($pdo, $hotel_id, $lang);
    $departmentName = getDepartmentName($pdo, $dep_id);

    $summarySql = "
      SELECT COUNT(*) AS total_requests
      FROM guest_requests
      WHERE hotel_id = ?
        AND dep_id = ?
        AND finished_by = ?
        AND created_at BETWEEN ? AND ?
    ";
    $stSummary = $pdo->prepare($summarySql);
    $stSummary->execute([
        $hotel_id,
        $dep_id,
        $employee_id,
        $from . ' 00:00:00',
        $to . ' 23:59:59',
    ]);
    $summary = $stSummary->fetch(PDO::FETCH_ASSOC) ?: [];
    $totalRequests = (int)($summary['total_requests'] ?? 0);

    $sql = "
      SELECT
        COALESCE(NULLIF(TRIM(r.reason_name_ar), ''), NULLIF(TRIM(r.reason_name_en), ''), 'N/A') AS reason_name_ar_first,
        COALESCE(NULLIF(TRIM(r.reason_name_en), ''), NULLIF(TRIM(r.reason_name_ar), ''), 'N/A') AS reason_name_en_first,
        COUNT(gr.req_id) AS total_requests
      FROM guest_requests gr
      LEFT JOIN reasons r ON r.reason_id = gr.reason_id
      WHERE gr.hotel_id = ?
        AND gr.dep_id = ?
        AND gr.finished_by = ?
        AND gr.created_at BETWEEN ? AND ?
      GROUP BY gr.reason_id, reason_name_ar_first, reason_name_en_first
      ORDER BY total_requests DESC, reason_name_en_first ASC
      LIMIT 100
    ";
    $st = $pdo->prepare($sql);
    $st->execute([
        $hotel_id,
        $dep_id,
        $employee_id,
        $from . ' 00:00:00',
        $to . ' 23:59:59',
    ]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $maxTotal = 0;
    $topReason = '';
    $topReasonCount = 0;
    foreach ($rows as $row) {
        $count = (int)$row['total_requests'];
        if ($count > $maxTotal) {
            $maxTotal = $count;
            $topReason = ($lang === 'en')
                ? (string)$row['reason_name_en_first']
                : (string)$row['reason_name_ar_first'];
            $topReasonCount = $count;
        }
    }

    $distinctReasons = count($rows);
    $title = ($lang === 'en')
        ? 'Guest Requests — Employee Executed Reasons'
        : 'طلبات النزلاء — أسباب ما نفذه الموظف';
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
          <div><b><?= h(($lang === 'en') ? 'Department' : 'القسم') ?>:</b> <?= h($departmentName) ?></div>
          <div><b><?= h(($lang === 'en') ? 'Employee' : 'الموظف') ?>:</b> <?= h($employee_name) ?></div>
          <div><b><?= h(($lang === 'en') ? 'Range' : 'الفترة') ?>:</b> <?= h($from) ?> → <?= h($to) ?></div>
        </div>
        <div class="badge"><?= h(($lang === 'en') ? 'Generated' : 'تاريخ الإنشاء') ?>: <?= h(date('Y-m-d H:i')) ?> • <?= h(($theme === 'print') ? 'PRINT' : 'DARK') ?></div>
      </div>

      <div class="sub" style="text-align:end;display:flex;flex-direction:column;align-items:flex-end;gap:6px">
        <img src="/mnar_hotel/assets/logo/mnar.png?v=2" alt="MNAR System Logo" style="height:80px;max-width:200px;object-fit:contain"/>
        <div class="pill"><?= h(($lang === 'en') ? 'Drill-down from employee report' : 'تفصيل من تقرير الموظف') ?></div>
      </div>
    </div>
  </div>

  <div class="grid">
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Executed Requests' : 'الطلبات المنفذة') ?></div>
      <div class="v"><?= $totalRequests ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Executed by selected employee' : 'نفذها الموظف المحدد') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Distinct Reasons' : 'عدد الأسباب المختلفة') ?></div>
      <div class="v"><?= $distinctReasons ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Grouped by reason' : 'مجمعة حسب السبب') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Top Reason' : 'أكثر سبب') ?></div>
      <div class="v"><?= h($topReason === '' ? '—' : (string)$topReasonCount) ?></div>
      <div class="hint"><?= h($topReason === '' ? (($lang === 'en') ? 'No data' : 'لا توجد بيانات') : $topReason) ?></div>
    </div>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Reasons by Frequency' : 'الأسباب حسب التكرار') ?></h2>

    <table>
      <thead>
        <tr>
          <th style="width:320px"><?= h(($lang === 'en') ? 'Reason' : 'السبب') ?></th>
          <th style="width:120px"><?= h(($lang === 'en') ? 'Count' : 'العدد') ?></th>
          <th style="width:120px"><?= h(($lang === 'en') ? 'Share %' : 'النسبة %') ?></th>
          <th><?= h(($lang === 'en') ? 'Visual' : 'تمثيل') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <?php
          $count = (int)$r['total_requests'];
          $share = ($totalRequests > 0) ? round(($count / $totalRequests) * 100, 1) : 0.0;
          $w = ($maxTotal > 0) ? (int)round(($count / $maxTotal) * 100) : 0;
          $reasonName = ($lang === 'en')
              ? (string)$r['reason_name_en_first']
              : (string)$r['reason_name_ar_first'];
        ?>
        <tr>
          <td><span class="pill"><?= h($reasonName) ?></span></td>
          <td><span class="pill"><?= $count ?></span></td>
          <td><?= h((string)$share) ?>%</td>
          <td><div class="barwrap"><div class="bar" style="width:<?= $w ?>%"></div></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($rows) === 0): ?>
        <tr><td colspan="4" class="muted"><?= h(($lang === 'en') ? 'No data in this range' : 'لا توجد بيانات خلال هذه الفترة') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

</div>
</body>
</html>
<?php
} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}