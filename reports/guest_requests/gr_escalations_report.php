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
.stack{display:flex;height:10px;border-radius:999px;overflow:hidden;background:#f3f4f6;border:1px solid var(--line)}
.seg{height:100%}
.seg.l1{background:var(--c4)} .seg.l2{background:var(--c5)}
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
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:linear-gradient(180deg,rgba(17,28,54,.92),rgba(15,27,52,.92));border:1px solid var(--line);
     border-radius:14px;padding:14px}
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
.barwrap{height:10px;background:rgba(255,255,255,.08);border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--brand),var(--brand2));border-radius:999px}
.stack{display:flex;height:10px;border-radius:999px;overflow:hidden;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.10)}
.seg{height:100%}
.seg.l1{background:#f59e0b} .seg.l2{background:#ef4444}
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
                $v = trim((string)(($lang === 'en') ? ($row['en'] ?? '') : ($row['ar'] ?? '')));
                if ($v !== '') return $v;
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
        COUNT(DISTINCT gr.req_id) AS total_requests,
        COUNT(e.esc_id) AS total_escalations,
        SUM(CASE WHEN e.esc_level IN ('LEVEL1','L1','DEPARTMENT_MANAGER','DEP_MANAGER','MANAGER') THEN 1 ELSE 0 END) AS lvl1_count,
        SUM(CASE WHEN e.esc_level IN ('LEVEL2','L2','GENERAL_MANAGER','GM') THEN 1 ELSE 0 END) AS lvl2_count
      FROM guest_requests gr
      LEFT JOIN escalations e ON e.req_id = gr.req_id
      WHERE gr.hotel_id = ?
        AND gr.created_at BETWEEN ? AND ?
    ";
    $stK = $pdo->prepare($kpiSql);
    $stK->execute([$hotel_id, $from . ' 00:00:00', $to . ' 23:59:59']);
    $kpi = $stK->fetch(PDO::FETCH_ASSOC) ?: [];

    $sql = "
      SELECT
        d.dep_name,
        COUNT(DISTINCT gr.req_id) AS reqs,
        COUNT(e.esc_id) AS esc_total,
        SUM(CASE WHEN e.esc_level IN ('LEVEL1','L1','DEPARTMENT_MANAGER','DEP_MANAGER','MANAGER') THEN 1 ELSE 0 END) AS lvl1,
        SUM(CASE WHEN e.esc_level IN ('LEVEL2','L2','GENERAL_MANAGER','GM') THEN 1 ELSE 0 END) AS lvl2
      FROM guest_requests gr
      JOIN departments d ON d.dep_id = gr.dep_id
      LEFT JOIN escalations e ON e.req_id = gr.req_id
      WHERE gr.hotel_id = ?
        AND gr.created_at BETWEEN ? AND ?
      GROUP BY d.dep_id, d.dep_name
      ORDER BY esc_total DESC, reqs DESC
      LIMIT 50
    ";
    $st = $pdo->prepare($sql);
    $st->execute([$hotel_id, $from . ' 00:00:00', $to . ' 23:59:59']);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $maxEsc = 1;
    foreach ($rows as $r) {
        $maxEsc = max($maxEsc, (int)$r['esc_total']);
    }

    $title = ($lang === 'en') ? 'Guest Requests — Escalations Report' : 'طلبات النزلاء — تقرير التصعيد';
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
        <div class="pill"><?= h(($lang === 'en') ? 'SLA & Escalations' : 'SLA والتصعيد') ?></div>
      </div>
    </div>
  </div>

  <div class="grid">
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Requests' : 'الطلبات') ?></div>
      <div class="v"><?= (int)($kpi['total_requests'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Distinct requests in range' : 'طلبات فريدة خلال الفترة') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Total Escalations' : 'إجمالي التصعيد') ?></div>
      <div class="v"><?= (int)($kpi['total_escalations'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'All escalation events' : 'كل أحداث التصعيد') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'L1 / L2 Split' : 'توزيع L1 / L2') ?></div>
      <div class="v"><?= (int)($kpi['lvl1_count'] ?? 0) ?> / <?= (int)($kpi['lvl2_count'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Department managers vs GM' : 'مدراء الأقسام مقابل المدير العام') ?></div>
    </div>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Departments — Escalations Comparison' : 'الأقسام — مقارنة التصعيد') ?></h2>

    <table>
      <thead>
        <tr>
          <th style="width:240px"><?= h(($lang === 'en') ? 'Department' : 'القسم') ?></th>
          <th style="width:90px"><?= h(($lang === 'en') ? 'Req' : 'طلب') ?></th>
          <th style="width:90px"><?= h(($lang === 'en') ? 'Esc' : 'تصعيد') ?></th>
          <th style="width:120px"><?= h(($lang === 'en') ? 'L1' : 'L1') ?></th>
          <th style="width:120px"><?= h(($lang === 'en') ? 'L2' : 'L2') ?></th>
          <th style="width:260px"><?= h(($lang === 'en') ? 'L1/L2 Mix' : 'توزيع L1/L2') ?></th>
          <th><?= h(($lang === 'en') ? 'Esc Chart' : 'رسم التصعيد') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <?php
          $req = (int)$r['reqs'];
          $esc = (int)$r['esc_total'];
          $l1  = (int)$r['lvl1'];
          $l2  = (int)$r['lvl2'];

          $base = max(1, $esc);
          $p1 = (int)round(($l1 / $base) * 100);
          $p2 = 100 - $p1;

          $w = (int)round(($esc / max(1, $maxEsc)) * 100);
          $cls = ($esc === 0) ? 'good' : (($l2 > 0) ? 'bad' : 'warn');
        ?>
        <tr>
          <td><span class="pill"><?= h($r['dep_name']) ?></span></td>
          <td><?= $req ?></td>
          <td><span class="score <?= h($cls) ?>"><?= $esc ?></span></td>
          <td><?= $l1 ?></td>
          <td><?= $l2 ?></td>
          <td>
            <div class="stack" title="L1/L2">
              <div class="seg l1" style="width:<?= $p1 ?>%"></div>
              <div class="seg l2" style="width:<?= $p2 ?>%"></div>
            </div>
            <div class="muted" style="font-size:11px;margin-top:6px">
              <?= h(($lang === 'en') ? 'Amber=L1, Red=L2' : 'الأصفر=L1، الأحمر=L2') ?>
            </div>
          </td>
          <td><div class="barwrap"><div class="bar" style="width:<?= $w ?>%"></div></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($rows) === 0): ?>
        <tr><td colspan="7" class="muted"><?= h(($lang === 'en') ? 'No data in this range' : 'لا توجد بيانات خلال هذه الفترة') ?></td></tr>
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