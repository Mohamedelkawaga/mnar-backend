<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function clamp01(float $v): float { return max(0.0, min(1.0, $v)); }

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
.pill.link{cursor:pointer;border-color:#93c5fd;background:#eff6ff;color:#1d4ed8;font-weight:700}
.barwrap{height:10px;background:#eef2ff;border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--c1),var(--c6));border-radius:999px}
.score{font-weight:900}.score.good{color:#059669}.score.warn{color:#b45309}.score.bad{color:#b91c1c}
.muted{color:var(--muted)}
.pagebreak{height:1px;break-after:page;page-break-after:always}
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
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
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
.pagebreak{height:1px;break-after:page;page-break-after:always}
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

try {
    $report_access = report_access_require($pdo);
    $payload = is_array($report_access['payload'] ?? null) ? $report_access['payload'] : [];
    $current_access_key = h((string)($report_access['access_key'] ?? ''));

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

    $CANCEL_VALUES = ['CANCELLED','CANCELED','CANCEL','CANCELED_BY_USER','CANCELLED_BY_USER'];
    $DONE_VALUES   = ['DONE','COMPLETED','FINISHED','CLOSED'];

    $hotelName = getHotelName($pdo, $hotel_id, $lang);

    $inCancel = implode(',', array_fill(0, count($CANCEL_VALUES), '?'));
    $inDone   = implode(',', array_fill(0, count($DONE_VALUES), '?'));

    $dashSql = "
      SELECT
        COUNT(*) AS total_requests,
        SUM(CASE WHEN (final_status IN ($inDone) OR status IN ($inDone) OR finished_at IS NOT NULL) THEN 1 ELSE 0 END) AS done_count,
        SUM(CASE WHEN (final_status IN ($inCancel) OR status IN ($inCancel)) THEN 1 ELSE 0 END) AS cancelled_count,
        SUM(CASE WHEN finished_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, created_at, finished_at) > COALESCE(sla_minutes,30) THEN 1 ELSE 0 END) AS late_done_count,
        SUM(CASE WHEN finished_at IS NULL AND TIMESTAMPDIFF(MINUTE, created_at, NOW()) > COALESCE(sla_minutes,30) THEN 1 ELSE 0 END) AS overdue_open_count
      FROM guest_requests
      WHERE hotel_id = ?
        AND created_at BETWEEN ? AND ?
    ";

    $dashParams = [];
    foreach ($DONE_VALUES as $v) $dashParams[] = $v;
    foreach ($DONE_VALUES as $v) $dashParams[] = $v;
    foreach ($CANCEL_VALUES as $v) $dashParams[] = $v;
    foreach ($CANCEL_VALUES as $v) $dashParams[] = $v;
    $dashParams[] = $hotel_id;
    $dashParams[] = $from . ' 00:00:00';
    $dashParams[] = $to . ' 23:59:59';

    $stDash = $pdo->prepare($dashSql);
    $stDash->execute($dashParams);
    $dash = $stDash->fetch(PDO::FETCH_ASSOC) ?: [];

    $roomsSql = "
      SELECT
        r.room_id,
        r.room_no,
        COUNT(gr.req_id) AS total_requests,
        SUM(CASE WHEN (gr.final_status IN ($inDone) OR gr.status IN ($inDone) OR gr.finished_at IS NOT NULL) THEN 1 ELSE 0 END) AS done_count,
        SUM(CASE WHEN (gr.final_status IN ($inCancel) OR gr.status IN ($inCancel)) THEN 1 ELSE 0 END) AS cancelled_count,
        SUM(CASE WHEN gr.finished_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, gr.created_at, gr.finished_at) > COALESCE(gr.sla_minutes,30) THEN 1 ELSE 0 END) AS late_done_count,
        SUM(CASE WHEN gr.finished_at IS NULL AND TIMESTAMPDIFF(MINUTE, gr.created_at, NOW()) > COALESCE(gr.sla_minutes,30) THEN 1 ELSE 0 END) AS overdue_open_count,
        ROUND(AVG(CASE WHEN gr.finished_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, gr.created_at, gr.finished_at) END), 2) AS avg_minutes,
        (
            SELECT COUNT(*)
            FROM escalations e
            WHERE e.req_id IN (
                SELECT req_id
                FROM guest_requests x
                WHERE x.hotel_id = gr.hotel_id
                  AND x.room_id = gr.room_id
                  AND x.created_at BETWEEN ? AND ?
            )
        ) AS escalations_count
      FROM guest_requests gr
      JOIN rooms r ON r.room_id = gr.room_id
      WHERE gr.hotel_id = ?
        AND gr.created_at BETWEEN ? AND ?
      GROUP BY r.room_id, r.room_no
      ORDER BY total_requests DESC, overdue_open_count DESC
      LIMIT 50
    ";

    $paramsRooms = [];
    foreach ($DONE_VALUES as $v) $paramsRooms[] = $v;
    foreach ($DONE_VALUES as $v) $paramsRooms[] = $v;
    foreach ($CANCEL_VALUES as $v) $paramsRooms[] = $v;
    foreach ($CANCEL_VALUES as $v) $paramsRooms[] = $v;
    $paramsRooms[] = $from . ' 00:00:00';
    $paramsRooms[] = $to . ' 23:59:59';
    $paramsRooms[] = $hotel_id;
    $paramsRooms[] = $from . ' 00:00:00';
    $paramsRooms[] = $to . ' 23:59:59';

    $stRooms = $pdo->prepare($roomsSql);
    $stRooms->execute($paramsRooms);
    $rooms = $stRooms->fetchAll(PDO::FETCH_ASSOC);

    $maxTotal = 0;
    foreach ($rooms as $r) {
        $maxTotal = max($maxTotal, (int)$r['total_requests']);
    }

    $title = ($lang === 'en') ? 'Guest Requests — Rooms Report' : 'طلبات النزلاء — تقرير الغرف';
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
        <img
          src="/mnar_hotel/assets/logo/mnar.png?v=2"
          alt="MNAR System Logo"
style="height:80px;max-width:200px;object-fit:contain"/>
        <div class="pill"><?= h(($lang === 'en') ? 'SLA & Escalations' : 'SLA والتصعيد') ?></div>
      </div>
    </div>
  </div>

  <div class="grid">
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Total Requests' : 'إجمالي الطلبات') ?></div>
      <div class="v"><?= (int)($dash['total_requests'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Created in selected range' : 'تم إنشاؤها خلال الفترة') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Done' : 'منتهية') ?></div>
      <div class="v"><?= (int)($dash['done_count'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Completed requests' : 'طلبات تم تنفيذها') ?></div>
    </div>
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Overdue (Open)' : 'متأخرة (مفتوحة)') ?></div>
      <div class="v"><?= (int)($dash['overdue_open_count'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Exceeded SLA and not finished' : 'تجاوزت SLA ولم تُغلق') ?></div>
    </div>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Top Rooms by Requests' : 'أكثر الغرف طلبًا') ?></h2>

    <table>
      <thead>
        <tr>
          <th style="width:120px"><?= h(($lang === 'en') ? 'Room' : 'الغرفة') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Total' : 'الإجمالي') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Done' : 'منتهية') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Late Done' : 'متأخرة (منتهية)') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Overdue Open' : 'متأخرة (مفتوحة)') ?></th>
          <th style="width:95px"><?= h(($lang === 'en') ? 'Canceled' : 'ملغاة') ?></th>
          <th style="width:120px"><?= h(($lang === 'en') ? 'Avg min' : 'متوسط (دقيقة)') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Escalations' : 'تصعيد') ?></th>
          <th><?= h(($lang === 'en') ? 'Visual' : 'تمثيل') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rooms as $r): ?>
        <?php
          $total = (int)$r['total_requests'];
          $w = ($maxTotal > 0) ? (int)round(($total / $maxTotal) * 100) : 0;
          $avg = $r['avg_minutes'];
          $avgF = ($avg === null) ? '—' : (string)$avg;
          $late = (int)$r['late_done_count'];
          $over = (int)$r['overdue_open_count'];
          $scoreCls = 'warn';
          if ($over === 0 && $late === 0) $scoreCls = 'good';
          if ($over > 0) $scoreCls = 'bad';

          $roomLink = '/mnar_hotel/reports/create_linked_room_reasons_access.php'
              . '?source_access_key=' . urlencode((string)($report_access['access_key'] ?? ''))
              . '&room_id=' . (int)$r['room_id']
              . '&redirect=1';
        ?>
        <tr>
          <td>
            <a href="<?= h($roomLink) ?>">
              <span class="pill link"><?= h($r['room_no']) ?></span>
            </a>
          </td>
          <td class="nowrap"><span class="pill"><?= $total ?></span></td>
          <td class="nowrap"><?= (int)$r['done_count'] ?></td>
          <td class="nowrap"><span class="score <?= h($late > 0 ? 'warn' : 'good') ?>"><?= $late ?></span></td>
          <td class="nowrap"><span class="score <?= h($over > 0 ? 'bad' : 'good') ?>"><?= $over ?></span></td>
          <td class="nowrap"><?= (int)$r['cancelled_count'] ?></td>
          <td class="nowrap"><span class="score <?= h($scoreCls) ?>"><?= h($avgF) ?></span></td>
          <td class="nowrap"><?= (int)$r['escalations_count'] ?></td>
          <td><div class="barwrap"><div class="bar" style="width:<?= $w ?>%"></div></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($rooms) === 0): ?>
        <tr><td colspan="9" class="muted"><?= h(($lang === 'en') ? 'No data in this range' : 'لا توجد بيانات خلال هذه الفترة') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>

    <div class="muted" style="margin-top:10px;font-size:11px">
      <?= h(($lang === 'en')
        ? 'Canceled is shown as a number only, as requested.'
        : 'الملغاة تظهر كرقم فقط كما طلبت.') ?>
    </div>
  </div>
</div>
</body>
</html>
<?php
} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}