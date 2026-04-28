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
.kpi:nth-child(2){border-left-color:var(--c2)}.kpi:nth-child(3){border-left-color:var(--c3)}.kpi:nth-child(4){border-left-color:var(--c4)}
.kpi .t{color:var(--muted);font-size:11px;margin-bottom:6px}.kpi .v{font-size:26px;font-weight:900}.kpi .hint{margin-top:6px;color:var(--muted);font-size:11px}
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
.score{font-weight:900}.score.good{color:#059669}.score.warn{color:#b45309}.score.bad{color:#b91c1c}
.muted{color:var(--muted)}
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
           background:radial-gradient(circle,rgba(124,58,237,.40),transparent 60%);top:-280px;filter:blur(0px)}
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
.score{font-weight:900}.score.good{color:var(--good)}.score.warn{color:var(--warn)}.score.bad{color:var(--bad)}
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
                if ($value !== '') {
                    return $value;
                }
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
                    if ($name !== '') {
                        return $name;
                    }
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

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $dep_id = (int)($payload['dep_id'] ?? 0);
    if ($dep_id <= 0) {
        json_fail('dep_id is required', 400);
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
    $departmentName = getDepartmentName($pdo, $dep_id);

    $dashSql = "
      SELECT
        COUNT(*) AS total_requests,
        SUM(CASE WHEN finished_at IS NOT NULL OR status = 'DONE' THEN 1 ELSE 0 END) AS executed_total,
        SUM(CASE WHEN finished_by IS NOT NULL AND final_status = 'LATE' THEN 1 ELSE 0 END) AS late_total,
        SUM(CASE WHEN finished_by IS NOT NULL AND final_status = 'IN_TIME' THEN 1 ELSE 0 END) AS intime_total
      FROM guest_requests
      WHERE hotel_id = ?
        AND dep_id = ?
        AND created_at BETWEEN ? AND ?
    ";
    $stDash = $pdo->prepare($dashSql);
    $stDash->execute([
        $hotel_id,
        $dep_id,
        $from . ' 00:00:00',
        $to . ' 23:59:59',
    ]);
    $dash = $stDash->fetch(PDO::FETCH_ASSOC) ?: [];

    $staffSql = "
      SELECT
        u.user_id,
        u.full_name,
        COALESCE(ex.executed_total, 0) AS executed_total,
        COALESCE(ex.late_total, 0) AS late_total,
        COALESCE(ex.intime_total, 0) AS intime_total,
        COALESCE(cr.created_total, 0) AS created_total
      FROM users_departments ud
      JOIN users u
        ON u.user_id = ud.user_id
       AND u.hotel_id = ud.hotel_id
      LEFT JOIN (
        SELECT
          gr.finished_by AS user_id,
          COUNT(gr.req_id) AS executed_total,
          SUM(CASE WHEN gr.final_status = 'LATE' THEN 1 ELSE 0 END) AS late_total,
          SUM(CASE WHEN gr.final_status = 'IN_TIME' THEN 1 ELSE 0 END) AS intime_total
        FROM guest_requests gr
        WHERE gr.hotel_id = ?
          AND gr.dep_id = ?
          AND gr.finished_by IS NOT NULL
          AND gr.created_at BETWEEN ? AND ?
        GROUP BY gr.finished_by
      ) ex ON ex.user_id = u.user_id
      LEFT JOIN (
        SELECT
          gr.created_by AS user_id,
          COUNT(gr.req_id) AS created_total
        FROM guest_requests gr
        WHERE gr.hotel_id = ?
          AND gr.dep_id = ?
          AND gr.created_by IS NOT NULL
          AND gr.created_at BETWEEN ? AND ?
        GROUP BY gr.created_by
      ) cr ON cr.user_id = u.user_id
      WHERE ud.hotel_id = ?
        AND ud.dep_id = ?
        AND u.is_active = 1
      ORDER BY executed_total DESC, intime_total DESC, created_total DESC, u.full_name ASC
    ";

    $stStaff = $pdo->prepare($staffSql);
    $stStaff->execute([
        $hotel_id,
        $dep_id,
        $from . ' 00:00:00',
        $to . ' 23:59:59',

        $hotel_id,
        $dep_id,
        $from . ' 00:00:00',
        $to . ' 23:59:59',

        $hotel_id,
        $dep_id,
    ]);
    $staffRows = $stStaff->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $maxExecuted = 0;
    foreach ($staffRows as $r) {
        $maxExecuted = max($maxExecuted, (int)$r['executed_total']);
    }

    $title = ($lang === 'en')
        ? 'Guest Requests — Department Staff Performance'
        : 'طلبات النزلاء — أداء موظفي القسم';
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
          <div><b><?= h(($lang === 'en') ? 'Range' : 'الفترة') ?>:</b> <?= h($from) ?> → <?= h($to) ?></div>
        </div>
        <div class="badge"><?= h(($lang === 'en') ? 'Generated' : 'تاريخ الإنشاء') ?>: <?= h(date('Y-m-d H:i')) ?> • <?= h(($theme === 'print') ? 'PRINT' : 'DARK') ?></div>
      </div>

      <div class="sub" style="text-align:end;display:flex;flex-direction:column;align-items:flex-end;gap:6px">
        <img
          src="/mnar_hotel/assets/logo/mnar.png?v=2"
          alt="MNAR System Logo"
style="height:80px;max-width:200px;object-fit:contain"/>
        <div class="pill"><?= h(($lang === 'en') ? 'Department drill-down' : 'تفصيل القسم') ?></div>
      </div>
    </div>
  </div>

  <div class="grid">
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Total Requests' : 'إجمالي الطلبات') ?></div>
      <div class="v"><?= (int)($dash['total_requests'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'All department requests' : 'كل طلبات القسم') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Executed' : 'المنفذ') ?></div>
      <div class="v"><?= (int)($dash['executed_total'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Finished by staff' : 'تم تنفيذها بواسطة الموظفين') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Late' : 'متأخر') ?></div>
      <div class="v"><?= (int)($dash['late_total'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Final status = LATE' : 'الحالة النهائية = LATE') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'In Time' : 'في الوقت') ?></div>
      <div class="v"><?= (int)($dash['intime_total'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Final status = IN_TIME' : 'الحالة النهائية = IN_TIME') ?></div>
    </div>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Department Staff Performance' : 'أداء موظفي القسم') ?></h2>

    <table>
      <thead>
        <tr>
          <th style="width:240px"><?= h(($lang === 'en') ? 'Employee' : 'الموظف') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Executed' : 'المنفذ') ?></th>
          <th style="width:90px"><?= h(($lang === 'en') ? 'Late' : 'متأخر') ?></th>
          <th style="width:90px"><?= h(($lang === 'en') ? 'In Time' : 'في الوقت') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Created' : 'المنشأ') ?></th>
          <th><?= h(($lang === 'en') ? 'Visual' : 'تمثيل') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($staffRows as $r): ?>
        <?php
          $executed = (int)$r['executed_total'];
          $late = (int)$r['late_total'];
          $intime = (int)$r['intime_total'];
          $created = (int)$r['created_total'];
          $w = ($maxExecuted > 0) ? (int)round(($executed / $maxExecuted) * 100) : 0;

          $empLink = '/mnar_hotel/reports/create_linked_employee_reasons_access.php'
              . '?source_access_key=' . urlencode((string)($report_access['access_key'] ?? ''))
              . '&employee_id=' . (int)$r['user_id']
              . '&redirect=1';
        ?>
        <tr>
          <td>
            <a href="<?= h($empLink) ?>">
              <span class="pill link"><?= h($r['full_name'] ?? '—') ?></span>
            </a>
          </td>
          <td class="nowrap"><span class="pill"><?= $executed ?></span></td>
          <td class="nowrap"><span class="score <?= h($late > 0 ? 'warn' : 'good') ?>"><?= $late ?></span></td>
          <td class="nowrap"><span class="score <?= h($intime > 0 ? 'good' : 'warn') ?>"><?= $intime ?></span></td>
          <td class="nowrap"><?= $created ?></td>
          <td><div class="barwrap"><div class="bar" style="width:<?= $w ?>%"></div></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($staffRows) === 0): ?>
        <tr><td colspan="6" class="muted"><?= h(($lang === 'en') ? 'No staff found for this department' : 'لا يوجد موظفون لهذا القسم') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>

    <div class="muted" style="margin-top:10px;font-size:11px">
      <?= h(($lang === 'en')
        ? 'Click any employee to open the executed reasons drill-down report.'
        : 'اضغط على أي موظف لفتح تقرير تفصيل أسباب الطلبات التي نفذها.') ?>
    </div>
  </div>
</div>
</body>
</html>
<?php
} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}