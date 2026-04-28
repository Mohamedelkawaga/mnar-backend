<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function fmtNum($v, int $decimals = 2): string
{
    if ($v === null || $v === '' || !is_numeric($v)) {
        return '—';
    }
    return number_format((float)$v, $decimals, '.', ',');
}

function cssTheme(string $theme): string
{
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
.kpiGrid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:#fff;border:1px solid var(--line);border-left:8px solid var(--c1);border-radius:12px;padding:14px}
.kpi:nth-child(2){border-left-color:var(--c2)}.kpi:nth-child(3){border-left-color:var(--c3)}.kpi:nth-child(4){border-left-color:var(--c4)}
.kpi .t{color:var(--muted);font-size:11px;margin-bottom:6px}.kpi .v{font-size:26px;font-weight:900}.kpi .hint{margin-top:6px;color:var(--muted);font-size:11px}
.section{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;margin-top:12px}
.section h2{font-size:13px;margin:0 0 10px;display:flex;align-items:center;gap:8px}
.dot{width:10px;height:10px;border-radius:999px;background:var(--c2)}
.chartGrid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.chartCard{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px}
.chartTitle{font-size:13px;font-weight:800;margin:0 0 8px}
.spark{background:#f8fafc;border:1px solid var(--line);border-radius:12px;padding:10px}
.metaRow{display:flex;justify-content:space-between;gap:12px;margin-top:8px;font-size:11px;color:var(--muted);flex-wrap:wrap}
table{width:100%;border-collapse:collapse}
th,td{border-bottom:1px solid var(--line);padding:9px 8px;font-size:12px;vertical-align:top}
th{color:#374151;font-weight:800;text-align:start}
tr:last-child td{border-bottom:none}
.pill{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;border:1px solid var(--line);color:#374151;background:#f9fafb}
.muted{color:var(--muted)}
.logo{height:60px;max-width:220px;object-fit:contain}
@media (max-width:960px){.kpiGrid,.chartGrid{grid-template-columns:1fr}}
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
           background:radial-gradient(circle,rgba(124,58,237,.40),transparent 60%);top:-280px;filter:blur(0px)}
html[dir="rtl"] .top:before{right:-220px} html[dir="ltr"] .top:before{left:-220px}
.top .row{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;position:relative}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px;line-height:1.6}
.badge{display:inline-block;padding:6px 10px;border-radius:999px;border:1px solid rgba(255,255,255,.16);
       background:rgba(15,23,42,.45);color:var(--muted);font-size:11px;margin-top:8px}
.kpiGrid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{background:linear-gradient(180deg,rgba(17,28,54,.92),rgba(15,27,52,.92));border:1px solid var(--line);
     border-radius:14px;padding:14px;position:relative;overflow:hidden}
.kpi:after{content:"";position:absolute;inset:0;background:radial-gradient(circle at 20% 10%,rgba(6,182,212,.18),transparent 55%);pointer-events:none}
.kpi .t{color:var(--muted);font-size:11px;margin-bottom:6px}
.kpi .v{font-size:26px;font-weight:900}
.kpi .hint{margin-top:6px;color:rgba(238,242,255,.55);font-size:11px}
.section{background:rgba(17,28,54,.70);border:1px solid var(--line);border-radius:16px;padding:14px;margin-top:12px}
.section h2{font-size:13px;margin:0 0 10px;display:flex;align-items:center;gap:8px}
.dot{width:10px;height:10px;border-radius:999px;background:linear-gradient(180deg,var(--brand),var(--brand2))}
.chartGrid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.chartCard{background:rgba(15,23,42,.55);border:1px solid rgba(255,255,255,.12);border-radius:14px;padding:12px}
.chartTitle{font-size:13px;font-weight:800;margin:0 0 8px}
.spark{background:rgba(15,23,42,.55);border:1px solid rgba(255,255,255,.12);border-radius:14px;padding:10px}
.metaRow{display:flex;justify-content:space-between;gap:12px;margin-top:8px;font-size:11px;color:var(--muted);flex-wrap:wrap}
table{width:100%;border-collapse:collapse}
th,td{border-bottom:1px solid rgba(255,255,255,.10);padding:9px 8px;font-size:12px;vertical-align:top}
th{color:rgba(238,242,255,.78);font-weight:800;text-align:start}
tr:last-child td{border-bottom:none}
.pill{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;border:1px solid rgba(255,255,255,.14);
      color:rgba(238,242,255,.78);background:rgba(15,23,42,.40)}
.muted{color:var(--muted)}
.logo{height:60px;max-width:220px;object-fit:contain}
@media (max-width:960px){.kpiGrid,.chartGrid{grid-template-columns:1fr}}
@media print{*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
CSS;
}

function buildSparkline(array $values, string $stroke1, string $stroke2, int $w = 860, int $h = 160, int $pad = 12): array
{
    $vals = array_values(array_filter($values, static fn($x) => $x !== null && $x !== '' && is_numeric($x)));
    if (count($vals) < 2) {
        return ['points' => '', 'min' => null, 'max' => null, 'last' => null, 'avg' => null];
    }

    $min = min($vals);
    $max = max($vals);

    if ((float)$min === (float)$max) {
        $min -= 1;
        $max += 1;
    }

    $n = count($vals);
    $innerW = $w - 2 * $pad;
    $innerH = $h - 2 * $pad;

    $pts = [];
    for ($i = 0; $i < $n; $i++) {
        $x = $pad + ($innerW * ($i / ($n - 1)));
        $t = ($vals[$i] - $min) / ($max - $min);
        $y = $pad + ($innerH * (1 - $t));
        $pts[] = round($x, 1) . ',' . round($y, 1);
    }

    return [
        'points' => implode(' ', $pts),
        'min'    => min($vals),
        'max'    => max($vals),
        'last'   => end($vals),
        'avg'    => array_sum($vals) / max(1, count($vals)),
        'c1'     => $stroke1,
        'c2'     => $stroke2,
    ];
}

function getHotelName(PDO $pdo, int $hotel_id, string $lang): string
{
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
                if ($v !== '') {
                    return $v;
                }
            }
        } catch (Throwable $e) {
        }
    }

    return $fallback;
}

function metricTitle(string $key, string $lang): string
{
    $map = [
        'occ'    => ['ar' => 'منحنى الإشغال OCC',        'en' => 'OCC Trend'],
        'arr'    => ['ar' => 'منحنى الوصول ARR',         'en' => 'ARR Trend'],
        'dep'    => ['ar' => 'منحنى المغادرة DEP',       'en' => 'DEP Trend'],
        'rm_rev' => ['ar' => 'منحنى إيراد الغرف',        'en' => 'Room Revenue Trend'],
        'tot_rev'=> ['ar' => 'منحنى إجمالي الإيراد',     'en' => 'Total Revenue Trend'],
        'adr'    => ['ar' => 'منحنى ADR',                'en' => 'ADR Trend'],
        'revpar' => ['ar' => 'منحنى RevPAR',             'en' => 'RevPAR Trend'],
    ];

    return $map[$key][$lang] ?? $key;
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

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        json_fail('Invalid date format, expected YYYY-MM-DD', 400);
    }

    $theme = ((string)($payload['theme'] ?? '') === 'print') ? 'print' : 'dark';
    $lang  = ((string)($payload['lang'] ?? '') === 'en') ? 'en' : 'ar';
    $dir   = ($lang === 'en') ? 'ltr' : 'rtl';

    $hotelName = getHotelName($pdo, $hotel_id, $lang);

    $sql = "
      SELECT
        dr_id,
        user_id,
        hotel_id,
        occ,
        arr,
        dep,
        rm_rev,
        tot_rev,
        adr,
        revpar,
        report_date,
        created_at
      FROM daily_reports
      WHERE hotel_id = :hotel_id
        AND report_date BETWEEN :from_date AND :to_date
      ORDER BY report_date ASC, dr_id ASC
    ";

    $st = $pdo->prepare($sql);
    $st->execute([
        ':hotel_id'  => $hotel_id,
        ':from_date' => $from,
        ':to_date'   => $to,
    ]);

    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $countRows = count($rows);

    $sumOcc = 0.0;
    $sumArr = 0.0;
    $sumTot = 0.0;
    $sumAdr = 0.0;

    $occVals = [];
    $arrVals = [];
    $depVals = [];
    $rmRevVals = [];
    $totRevVals = [];
    $adrVals = [];
    $revparVals = [];

    foreach ($rows as $r) {
        $occ = is_numeric($r['occ'] ?? null) ? (float)$r['occ'] : 0.0;
        $arr = is_numeric($r['arr'] ?? null) ? (float)$r['arr'] : 0.0;
        $dep = is_numeric($r['dep'] ?? null) ? (float)$r['dep'] : 0.0;
        $rm  = is_numeric($r['rm_rev'] ?? null) ? (float)$r['rm_rev'] : 0.0;
        $tot = is_numeric($r['tot_rev'] ?? null) ? (float)$r['tot_rev'] : 0.0;
        $adr = is_numeric($r['adr'] ?? null) ? (float)$r['adr'] : 0.0;
        $rev = is_numeric($r['revpar'] ?? null) ? (float)$r['revpar'] : 0.0;

        $sumOcc += $occ;
        $sumArr += $arr;
        $sumTot += $tot;
        $sumAdr += $adr;

        $occVals[]    = $occ;
        $arrVals[]    = $arr;
        $depVals[]    = $dep;
        $rmRevVals[]  = $rm;
        $totRevVals[] = $tot;
        $adrVals[]    = $adr;
        $revparVals[] = $rev;
    }

    $avgOcc = $countRows > 0 ? ($sumOcc / $countRows) : null;
    $avgArr = $countRows > 0 ? ($sumArr / $countRows) : null;
    $avgTot = $countRows > 0 ? ($sumTot / $countRows) : null;
    $avgAdr = $countRows > 0 ? ($sumAdr / $countRows) : null;

    $chartConfigs = [
        'occ'    => ['vals' => $occVals,    'c1' => '#7c3aed', 'c2' => '#06b6d4'],
        'arr'    => ['vals' => $arrVals,    'c1' => '#2563eb', 'c2' => '#06b6d4'],
        'dep'    => ['vals' => $depVals,    'c1' => '#059669', 'c2' => '#22c55e'],
        'rm_rev' => ['vals' => $rmRevVals,  'c1' => '#f59e0b', 'c2' => '#f97316'],
        'tot_rev'=> ['vals' => $totRevVals, 'c1' => '#ef4444', 'c2' => '#ec4899'],
        'adr'    => ['vals' => $adrVals,    'c1' => '#8b5cf6', 'c2' => '#3b82f6'],
        'revpar' => ['vals' => $revparVals, 'c1' => '#14b8a6', 'c2' => '#06b6d4'],
    ];

    $charts = [];
    foreach ($chartConfigs as $key => $cfg) {
        $charts[$key] = buildSparkline($cfg['vals'], $cfg['c1'], $cfg['c2']);
    }

    $title = ($lang === 'en')
        ? 'Daily Reports — Trends Report'
        : 'التقارير اليومية — تقرير المنحنيات';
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
        <div class="badge">
          <?= h(($lang === 'en') ? 'Generated' : 'تاريخ الإنشاء') ?>:
          <?= h(date('Y-m-d H:i')) ?> •
          <?= h(($theme === 'print') ? 'PRINT' : 'DARK') ?>
        </div>
      </div>

      <div class="sub" style="text-align:end;display:flex;flex-direction:column;align-items:flex-end;gap:6px">
        <img src="/mnar_hotel/assets/logo/mnar.png?v=2" alt="MNAR System Logo" class="logo"/>
        <div class="pill"><?= h(($lang === 'en') ? 'Daily Metrics & Trends' : 'المؤشرات والمنحنيات اليومية') ?></div>
      </div>
    </div>
  </div>

  <div class="kpiGrid">
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Average OCC' : 'متوسط OCC') ?></div>
      <div class="v"><?= h(fmtNum($avgOcc, 2)) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Average occupancy in selected range' : 'متوسط الإشغال خلال الفترة المحددة') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Average ARR' : 'متوسط ARR') ?></div>
      <div class="v"><?= h(fmtNum($avgArr, 2)) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Average arrivals in selected range' : 'متوسط الوصول خلال الفترة المحددة') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Average Total Revenue' : 'متوسط إجمالي الإيراد') ?></div>
      <div class="v"><?= h(fmtNum($avgTot, 2)) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Average total revenue in selected range' : 'متوسط إجمالي الإيراد خلال الفترة المحددة') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Average ADR' : 'متوسط ADR') ?></div>
      <div class="v"><?= h(fmtNum($avgAdr, 2)) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Average ADR in selected range' : 'متوسط ADR خلال الفترة المحددة') ?></div>
    </div>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Daily Metrics Trends' : 'منحنيات المؤشرات اليومية') ?></h2>

    <div class="chartGrid">
      <?php foreach (['occ', 'arr', 'dep', 'rm_rev', 'tot_rev', 'adr', 'revpar'] as $metric): ?>
        <?php $ch = $charts[$metric] ?? ['points' => '']; ?>
        <div class="chartCard">
          <div class="chartTitle"><?= h(metricTitle($metric, $lang)) ?></div>
          <div class="spark">
            <?php if (($ch['points'] ?? '') !== ''): ?>
              <svg width="100%" viewBox="0 0 860 160" preserveAspectRatio="none" aria-label="<?= h($metric) ?>">
                <defs>
                  <linearGradient id="g_<?= h($metric) ?>" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0" stop-color="<?= h($ch['c1']) ?>"/>
                    <stop offset="1" stop-color="<?= h($ch['c2']) ?>"/>
                  </linearGradient>
                </defs>
                <polyline
                  fill="none"
                  stroke="url(#g_<?= h($metric) ?>)"
                  stroke-width="3"
                  points="<?= h($ch['points']) ?>"
                />
                <line x1="12" y1="148" x2="848" y2="148" stroke="rgba(255,255,255,.12)" stroke-width="1"/>
              </svg>
              <div class="metaRow">
                <span><?= h(($lang === 'en') ? 'Min' : 'أقل') ?>: <?= h(fmtNum($ch['min'] ?? null, 2)) ?></span>
                <span><?= h(($lang === 'en') ? 'Max' : 'أعلى') ?>: <?= h(fmtNum($ch['max'] ?? null, 2)) ?></span>
                <span><?= h(($lang === 'en') ? 'Avg' : 'المتوسط') ?>: <?= h(fmtNum($ch['avg'] ?? null, 2)) ?></span>
                <span><?= h(($lang === 'en') ? 'Last' : 'آخر قيمة') ?>: <?= h(fmtNum($ch['last'] ?? null, 2)) ?></span>
              </div>
            <?php else: ?>
              <div class="muted"><?= h(($lang === 'en') ? 'Not enough data to draw chart' : 'لا توجد بيانات كافية لرسم المخطط') ?></div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Daily Values Summary' : 'ملخص القيم اليومية') ?></h2>

    <table>
      <thead>
        <tr>
          <th style="width:120px"><?= h(($lang === 'en') ? 'Date' : 'التاريخ') ?></th>
          <th><?= h('OCC') ?></th>
          <th><?= h('ARR') ?></th>
          <th><?= h('DEP') ?></th>
          <th><?= h(($lang === 'en') ? 'Room Revenue' : 'إيراد الغرف') ?></th>
          <th><?= h(($lang === 'en') ? 'Total Revenue' : 'إجمالي الإيراد') ?></th>
          <th><?= h('ADR') ?></th>
          <th><?= h('RevPAR') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><span class="pill"><?= h((string)($r['report_date'] ?? '')) ?></span></td>
          <td><?= h(fmtNum($r['occ'] ?? null, 2)) ?></td>
          <td><?= h(fmtNum($r['arr'] ?? null, 2)) ?></td>
          <td><?= h(fmtNum($r['dep'] ?? null, 2)) ?></td>
          <td><?= h(fmtNum($r['rm_rev'] ?? null, 2)) ?></td>
          <td><?= h(fmtNum($r['tot_rev'] ?? null, 2)) ?></td>
          <td><?= h(fmtNum($r['adr'] ?? null, 2)) ?></td>
          <td><?= h(fmtNum($r['revpar'] ?? null, 2)) ?></td>
        </tr>
      <?php endforeach; ?>

      <?php if (count($rows) === 0): ?>
        <tr>
          <td colspan="8" class="muted">
            <?= h(($lang === 'en') ? 'No data in this range' : 'لا توجد بيانات خلال هذه الفترة') ?>
          </td>
        </tr>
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