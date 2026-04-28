<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function clamp01(float $v): float { return max(0.0, min(1.0, $v)); }

function buildSparkline(array $values, int $w = 640, int $h = 120, int $pad = 10): array {
    $vals = array_values(array_filter($values, fn($x) => $x !== null && $x !== '' && is_numeric($x)));
    if (count($vals) < 2) {
        return ['points' => '', 'min' => null, 'max' => null];
    }

    $min = min($vals);
    $max = max($vals);
    if ($min === $max) {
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

    return ['points' => implode(' ', $pts), 'min' => $min, 'max' => $max];
}

function strv($v): string
{
    return trim((string)($v ?? ''));
}

function cssTheme(string $theme): string
{
    if ($theme === 'print') {
        return <<<CSS
:root{
  --bg:#ffffff;
  --paper:#ffffff;
  --card:#ffffff;
  --line:#e5e7eb;
  --ink:#111827;
  --muted:#6b7280;

  --c1:#2563eb;
  --c2:#7c3aed;
  --c3:#059669;
  --c4:#f59e0b;
  --c5:#ef4444;
  --c6:#06b6d4;
}

*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:Arial, sans-serif}
.page{padding:26px}

.top{
  background:linear-gradient(180deg,#f8fafc,#ffffff);
  border:1px solid var(--line);
  border-radius:14px;
  padding:16px 18px;
  margin-bottom:14px;
}
.top .row{display:flex;justify-content:space-between;align-items:flex-end;gap:18px}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px;line-height:1.6}
.badge{
  display:inline-block;
  padding:6px 10px;
  border-radius:999px;
  border:1px solid var(--line);
  background:#fff;
  color:var(--muted);
  font-size:11px;
  margin-top:8px;
}

.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{
  background:#fff;
  border:1px solid var(--line);
  border-left:8px solid var(--c1);
  border-radius:12px;
  padding:14px;
}
.kpi:nth-child(2){border-left-color:var(--c2)}
.kpi:nth-child(3){border-left-color:var(--c3)}
.kpi .t{color:var(--muted);font-size:11px;margin-bottom:6px}
.kpi .v{font-size:26px;font-weight:900}
.kpi .hint{margin-top:6px;color:var(--muted);font-size:11px}

.section{
  background:#fff;
  border:1px solid var(--line);
  border-radius:14px;
  padding:14px;
  margin-top:12px;
}
.section h2{
  font-size:13px;margin:0 0 10px;
  display:flex;align-items:center;gap:8px
}
.dot{width:10px;height:10px;border-radius:999px;background:var(--c2)}
.section:nth-of-type(2) .dot{background:var(--c4)}
.section:nth-of-type(3) .dot{background:var(--c6)}
.section:nth-of-type(4) .dot{background:var(--c1)}
.section:nth-of-type(5) .dot{background:var(--c3)}

.split{display:grid;grid-template-columns:1fr 1fr;gap:12px}
table{width:100%;border-collapse:collapse}
th,td{border-bottom:1px solid var(--line);padding:9px 8px;font-size:12px;vertical-align:top}
th{color:#374151;font-weight:800;text-align:start}
tr:last-child td{border-bottom:none}

.pill{
  display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;
  border:1px solid var(--line);color:#374151;background:#f9fafb
}

.score{font-weight:900}
.score.good{color:#059669}
.score.warn{color:#b45309}
.score.bad{color:#b91c1c}

.barwrap{height:10px;background:#eef2ff;border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--c1),var(--c6));border-radius:999px}

.spark{
  background:#f8fafc;
  border:1px solid var(--line);
  border-radius:12px;
  padding:10px;
}

.comment{white-space:pre-wrap;line-height:1.6;color:#111827}
.muted{color:var(--muted)}
.pagebreak{height:1px;break-after:page;page-break-after:always}

@media print{
  body{background:#fff}
  .page{padding:12mm}
  .kpi,.section,.top{break-inside:avoid}
  *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
CSS;
    }

    return <<<CSS
:root{
  --bg:#0b1220;
  --paper:#0f172a;
  --card:#111c36;
  --card2:#0f1b34;
  --line:rgba(255,255,255,.10);
  --ink:#eef2ff;
  --muted:rgba(238,242,255,.72);
  --brand:#7c3aed;
  --brand2:#06b6d4;
  --good:#22c55e;
  --warn:#f59e0b;
  --bad:#ef4444;
}
*{box-sizing:border-box}
body{margin:0;background:linear-gradient(180deg,var(--bg),#050814);color:var(--ink);font-family:Arial,sans-serif}
.page{padding:26px}
.top{
  background:linear-gradient(135deg,rgba(124,58,237,.35),rgba(6,182,212,.25));
  border:1px solid var(--line);
  border-radius:16px;
  padding:16px 18px;
  margin-bottom:14px;
  position:relative;
  overflow:hidden;
}
.top:before{
  content:"";
  position:absolute;
  width:480px;height:480px;
  border-radius:50%;
  background:radial-gradient(circle,rgba(124,58,237,.40),transparent 60%);
  top:-280px;
  filter:blur(0px);
}
html[dir="rtl"] .top:before{right:-220px}
html[dir="ltr"] .top:before{left:-220px}
.top .row{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;position:relative}
.h1{font-size:20px;font-weight:800;margin:0 0 6px}
.sub{color:var(--muted);font-size:12px;line-height:1.6}
.badge{
  display:inline-block;
  padding:6px 10px;
  border-radius:999px;
  border:1px solid rgba(255,255,255,.16);
  background:rgba(15,23,42,.45);
  color:var(--muted);
  font-size:11px;
  margin-top:8px;
}

.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi{
  background:linear-gradient(180deg,rgba(17,28,54,.92),rgba(15,27,52,.92));
  border:1px solid var(--line);
  border-radius:14px;
  padding:14px;
  position:relative;
  overflow:hidden;
}
.kpi:after{
  content:"";
  position:absolute;inset:0;
  background:radial-gradient(circle at 20% 10%, rgba(6,182,212,.18), transparent 55%);
  pointer-events:none;
}
.kpi .t{color:var(--muted);font-size:11px;margin-bottom:6px}
.kpi .v{font-size:26px;font-weight:900}
.kpi .hint{margin-top:6px;color:rgba(238,242,255,.55);font-size:11px}

.section{
  background:rgba(17,28,54,.70);
  border:1px solid var(--line);
  border-radius:16px;
  padding:14px;
  margin-top:12px;
}
.section h2{
  font-size:13px;margin:0 0 10px;
  display:flex;align-items:center;gap:8px
}
.dot{width:10px;height:10px;border-radius:999px;background:linear-gradient(180deg,var(--brand),var(--brand2))}
.split{display:grid;grid-template-columns:1fr 1fr;gap:12px}

table{width:100%;border-collapse:collapse}
th,td{border-bottom:1px solid rgba(255,255,255,.10);padding:9px 8px;font-size:12px;vertical-align:top}
th{color:rgba(238,242,255,.78);font-weight:800;text-align:start}
tr:last-child td{border-bottom:none}

.barwrap{height:10px;background:rgba(255,255,255,.08);border-radius:999px;overflow:hidden}
.bar{height:100%;background:linear-gradient(90deg,var(--brand),var(--brand2));border-radius:999px}
.pill{
  display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;
  border:1px solid rgba(255,255,255,.14);color:rgba(238,242,255,.78);background:rgba(15,23,42,.40)
}
.score{font-weight:900}
.score.good{color:var(--good)}
.score.warn{color:var(--warn)}
.score.bad{color:var(--bad)}

.spark{
  background:rgba(15,23,42,.55);
  border:1px solid rgba(255,255,255,.12);
  border-radius:14px;
  padding:10px;
}

.comment{white-space:pre-wrap;line-height:1.6;color:rgba(238,242,255,.88)}
.muted{color:var(--muted)}
.pagebreak{height:1px;break-after:page;page-break-after:always}
@media print{
  body{background:#fff;color:#111}
  .page{padding:12mm}
  .top,.kpi,.section{break-inside:avoid}
  *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
CSS;
}

function sparkAxisStroke(string $theme): string
{
    return $theme === 'print' ? '#cbd5e1' : 'rgba(255,255,255,.12)';
}

function getSummarySectionBg(string $theme, string $kind): string
{
    if ($theme === 'print') {
        return $kind === 'best' ? '#faf5ff' : '#fff7ed';
    }

    return 'rgba(15,23,42,.45)';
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
                $value = trim((string)(($lang === 'en') ? ($row['en'] ?? '') : ($row['ar'] ?? '')));
                if ($value !== '') {
                    return $value;
                }
            }
        } catch (Throwable $e) {
        }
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

    $lang = strtolower(strv($payload['lang'] ?? 'ar'));
    $lang = ($lang === 'en') ? 'en' : 'ar';
    $theme = ((string)($payload['theme'] ?? '') === 'print') ? 'print' : 'dark';

    $from = strv($payload['from'] ?? '');
    $to   = strv($payload['to'] ?? '');
    $min_answers = max(0, (int)($payload['min_answers'] ?? 5));

    $dateSql = '';
    $paramsBase = [':hid' => $hotel_id];

    if ($from !== '' && $to !== '') {
        $dateSql = " AND s.GCS_CREATED_AT BETWEEN :from AND :to ";
        $paramsBase[':from'] = $from . ' 00:00:00';
        $paramsBase[':to']   = $to . ' 23:59:59';
    }

    $hotelName = getHotelName($pdo, $hotel_id, $lang);

    $qText = ($lang === 'en') ? "q.GCQ_TEXT_EN" : "q.GCQ_TEXT_AR";

    $stmt = $pdo->prepare("
        SELECT
          COUNT(DISTINCT s.GCS_ID) AS surveys_count,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS overall_avg
        FROM GC_SURVEYS s
        LEFT JOIN GC_SURVEY_ANSWERS a ON a.GCA_SURVEY_ID = s.GCS_ID
        WHERE s.GCS_HOTEL_ID = :hid
        $dateSql
    ");
    $stmt->execute($paramsBase);
    $dashboard = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
        'surveys_count' => 0,
        'answers_count' => 0,
        'overall_avg'   => null,
    ];

    $stmt = $pdo->prepare("
        SELECT
          q.GCQ_ID,
          q.GCQ_TEXT_AR,
          q.GCQ_TEXT_EN,
          q.GCQ_SORT_ORDER,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        LEFT JOIN GC_SURVEY_ANSWERS a ON a.GCA_QUESTION_ID = q.GCQ_ID
        LEFT JOIN GC_SURVEYS s ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE q.GCQ_IS_ACTIVE = 1
          AND s.GCS_HOTEL_ID = :hid
          $dateSql
        GROUP BY q.GCQ_ID, q.GCQ_TEXT_AR, q.GCQ_TEXT_EN, q.GCQ_SORT_ORDER
        ORDER BY q.GCQ_SORT_ORDER ASC, q.GCQ_ID ASC
    ");
    $stmt->execute($paramsBase);
    $avg_per_question = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $paramsBW = $paramsBase;
    $paramsBW[':min_answers'] = $min_answers;

    $bestStmt = $pdo->prepare("
        SELECT
          q.GCQ_ID,
          q.GCQ_TEXT_AR,
          q.GCQ_TEXT_EN,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        JOIN GC_SURVEY_ANSWERS a ON a.GCA_QUESTION_ID = q.GCQ_ID
        JOIN GC_SURVEYS s ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE s.GCS_HOTEL_ID = :hid
          $dateSql
        GROUP BY q.GCQ_ID, q.GCQ_TEXT_AR, q.GCQ_TEXT_EN
        HAVING COUNT(a.GCA_ID) >= :min_answers
        ORDER BY avg_rate DESC, q.GCQ_ID ASC
        LIMIT 5
    ");
    $bestStmt->execute($paramsBW);
    $best_questions = $bestStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $worstStmt = $pdo->prepare("
        SELECT
          q.GCQ_ID,
          q.GCQ_TEXT_AR,
          q.GCQ_TEXT_EN,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        JOIN GC_SURVEY_ANSWERS a ON a.GCA_QUESTION_ID = q.GCQ_ID
        JOIN GC_SURVEYS s ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE s.GCS_HOTEL_ID = :hid
          $dateSql
        GROUP BY q.GCQ_ID, q.GCQ_TEXT_AR, q.GCQ_TEXT_EN
        HAVING COUNT(a.GCA_ID) >= :min_answers
        ORDER BY avg_rate ASC, q.GCQ_ID ASC
        LIMIT 5
    ");
    $worstStmt->execute($paramsBW);
    $worst_questions = $worstStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT
          COALESCE(s.GCS_BOOKING_SOURCE, 'UNKNOWN') AS booking_source,
          COUNT(DISTINCT s.GCS_ID) AS surveys_count,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_SURVEYS s
        LEFT JOIN GC_SURVEY_ANSWERS a ON a.GCA_SURVEY_ID = s.GCS_ID
        WHERE s.GCS_HOTEL_ID = :hid
        $dateSql
        GROUP BY booking_source
        ORDER BY surveys_count DESC, booking_source ASC
    ");
    $stmt->execute($paramsBase);
    $by_booking_source = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT
          DATE(s.GCS_CREATED_AT) AS day,
          COUNT(DISTINCT s.GCS_ID) AS surveys_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_SURVEYS s
        LEFT JOIN GC_SURVEY_ANSWERS a ON a.GCA_SURVEY_ID = s.GCS_ID
        WHERE s.GCS_HOTEL_ID = :hid
        $dateSql
        GROUP BY DATE(s.GCS_CREATED_AT)
        ORDER BY day ASC
    ");
    $stmt->execute($paramsBase);
    $daily_trend = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT
          s.GCS_ID,
          s.GCS_CREATED_AT,
          s.GCS_EVENT_TYPE,
          s.GCS_BOOKING_SOURCE,
          s.GCS_CONFIRMATION_ID,
          s.GCS_COMMENT
        FROM GC_SURVEYS s
        WHERE s.GCS_HOTEL_ID = :hid
        $dateSql
          AND s.GCS_COMMENT IS NOT NULL
          AND TRIM(s.GCS_COMMENT) <> ''
        ORDER BY s.GCS_CREATED_AT DESC
    ");
    $stmt->execute($paramsBase);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $rangeText = ($from !== '' && $to !== '')
        ? (($lang === 'en') ? "From $from to $to" : "من $from إلى $to")
        : (($lang === 'en') ? "All time" : "كل الوقت");

    $trendVals = array_map(fn($r) => $r['avg_rate'] ?? null, $daily_trend);
    $spark = buildSparkline($trendVals, 760, 140, 12);

    $dir = ($lang === 'en') ? 'ltr' : 'rtl';
    $htmlLang = ($lang === 'en') ? 'en' : 'ar';

    $title = ($lang === 'en')
        ? 'Guest Feedback Report — Summary & Details'
        : 'تقرير آراء النزلاء — ملخص وتفاصيل';

    $lblRange = ($lang === 'en') ? 'Range' : 'الفترة';
    $lblHotel = ($lang === 'en') ? 'Hotel' : 'الفندق';
?>
<!doctype html>
<html lang="<?= h($htmlLang) ?>" dir="<?= h($dir) ?>">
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
          <div><b><?= h($lblHotel) ?>:</b> <?= h($hotelName) ?></div>
          <div><b><?= h($lblRange) ?>:</b> <?= h($rangeText) ?></div>
        </div>
        <div class="badge">
          <?= h(($lang === 'en') ? 'Generated' : 'تاريخ الإنشاء') ?>: <?= h(date('Y-m-d H:i')) ?>
          <?php if ($theme === 'print'): ?> • PRINT<?php else: ?> • DARK<?php endif; ?>
        </div>
      </div>
      <div class="sub" style="text-align:end">
        <div class="pill"><?= h(($lang === 'en') ? 'Rating scale: 1..5' : 'مقياس التقييم: 1..5') ?></div>
        <div style="height:8px"></div>
        <div class="pill">
          <?= h(($lang === 'en') ? 'Report: Summary + Details' : 'التقرير: ملخص + تفاصيل') ?>
        </div>
      </div>
    </div>
  </div>

  <div class="grid">
    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Surveys' : 'عدد الاستبيانات') ?></div>
      <div class="v"><?= (int)($dashboard['surveys_count'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Total forms entered' : 'إجمالي النماذج المُدخلة') ?></div>
    </div>

    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Answers' : 'عدد الإجابات') ?></div>
      <div class="v"><?= (int)($dashboard['answers_count'] ?? 0) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Total saved ratings' : 'إجمالي التقييمات المحفوظة') ?></div>
    </div>

    <div class="kpi">
      <div class="t"><?= h(($lang === 'en') ? 'Overall Avg' : 'المتوسط العام') ?></div>
      <?php
        $ov = $dashboard['overall_avg'] ?? null;
        $cls = 'warn';
        if ($ov === null || $ov === '') {
            $cls = 'warn';
        } elseif ((float)$ov >= 4.2) {
            $cls = 'good';
        } elseif ((float)$ov <= 2.8) {
            $cls = 'bad';
        }
      ?>
      <div class="v score <?= h($cls) ?>"><?= h(($ov === null || $ov === '') ? '—' : $ov) ?></div>
      <div class="hint"><?= h(($lang === 'en') ? 'Across all questions' : 'على جميع الأسئلة') ?></div>
    </div>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Executive Summary' : 'الملخص التنفيذي') ?></h2>
    <div class="split">
      <div class="section" style="margin-top:0;background:<?= h(getSummarySectionBg($theme, 'best')) ?>">
        <h2 style="margin-bottom:8px"><span class="dot"></span><?= h(($lang === 'en') ? 'Top 5 Questions' : 'أفضل 5 أسئلة') ?></h2>
        <table>
          <thead>
            <tr>
              <th><?= h(($lang === 'en') ? 'Question' : 'السؤال') ?></th>
              <th style="width:90px"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
              <th style="width:90px"><?= h(($lang === 'en') ? 'Count' : 'العدد') ?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($best_questions as $r): ?>
            <?php
              $avg = (float)($r['avg_rate'] ?? 0);
              $w = (int)round(clamp01($avg / 5.0) * 100);
              $questionText = ($lang === 'en')
                  ? (string)($r['GCQ_TEXT_EN'] ?? '')
                  : (string)($r['GCQ_TEXT_AR'] ?? '');
            ?>
            <tr>
              <td>
                <?= h($questionText) ?>
                <div class="barwrap" style="margin-top:6px"><div class="bar" style="width:<?= $w ?>%"></div></div>
              </td>
              <td class="nowrap"><span class="score good"><?= h($r['avg_rate'] ?? '0.00') ?></span></td>
              <td class="nowrap"><span class="pill"><?= (int)($r['answers_count'] ?? 0) ?></span></td>
            </tr>
          <?php endforeach; ?>
          <?php if (count($best_questions) === 0): ?>
            <tr><td colspan="3" class="muted"><?= h(($lang === 'en') ? 'No data' : 'لا توجد بيانات') ?></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="section" style="margin-top:0;background:<?= h(getSummarySectionBg($theme, 'worst')) ?>">
        <h2 style="margin-bottom:8px"><span class="dot"></span><?= h(($lang === 'en') ? 'Bottom 5 Questions' : 'أسوأ 5 أسئلة') ?></h2>
        <table>
          <thead>
            <tr>
              <th><?= h(($lang === 'en') ? 'Question' : 'السؤال') ?></th>
              <th style="width:90px"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
              <th style="width:90px"><?= h(($lang === 'en') ? 'Count' : 'العدد') ?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($worst_questions as $r): ?>
            <?php
              $avg = (float)($r['avg_rate'] ?? 0);
              $w = (int)round(clamp01($avg / 5.0) * 100);
              $questionText = ($lang === 'en')
                  ? (string)($r['GCQ_TEXT_EN'] ?? '')
                  : (string)($r['GCQ_TEXT_AR'] ?? '');
            ?>
            <tr>
              <td>
                <?= h($questionText) ?>
                <div class="barwrap" style="margin-top:6px"><div class="bar" style="width:<?= $w ?>%"></div></div>
              </td>
              <td class="nowrap"><span class="score bad"><?= h($r['avg_rate'] ?? '0.00') ?></span></td>
              <td class="nowrap"><span class="pill"><?= (int)($r['answers_count'] ?? 0) ?></span></td>
            </tr>
          <?php endforeach; ?>
          <?php if (count($worst_questions) === 0): ?>
            <tr><td colspan="3" class="muted"><?= h(($lang === 'en') ? 'No data' : 'لا توجد بيانات') ?></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="pagebreak"></div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Daily Trend (Avg Rate)' : 'الاتجاه اليومي (متوسط التقييم)') ?></h2>
    <div class="spark">
      <?php if ($spark['points'] !== ''): ?>
        <svg width="100%" viewBox="0 0 760 140" preserveAspectRatio="none" aria-label="trend">
          <defs>
            <linearGradient id="g" x1="0" y1="0" x2="1" y2="0">
              <stop offset="0" stop-color="#7c3aed"/>
              <stop offset="1" stop-color="#06b6d4"/>
            </linearGradient>
          </defs>
          <polyline fill="none" stroke="url(#g)" stroke-width="3" points="<?= h($spark['points']) ?>"/>
          <line x1="12" y1="128" x2="748" y2="128" stroke="<?= h(sparkAxisStroke($theme)) ?>" stroke-width="1"/>
        </svg>
        <div class="muted" style="display:flex;justify-content:space-between;font-size:11px;margin-top:6px">
          <span><?= h(($lang === 'en') ? 'Min' : 'أقل') ?>: <?= h(number_format((float)$spark['min'], 2)) ?></span>
          <span><?= h(($lang === 'en') ? 'Max' : 'أعلى') ?>: <?= h(number_format((float)$spark['max'], 2)) ?></span>
        </div>
      <?php else: ?>
        <div class="muted"><?= h(($lang === 'en') ? 'Not enough data to draw chart' : 'لا توجد بيانات كافية لرسم المخطط') ?></div>
      <?php endif; ?>
    </div>

    <table style="margin-top:10px">
      <thead>
        <tr>
          <th style="width:140px"><?= h(($lang === 'en') ? 'Day' : 'اليوم') ?></th>
          <th style="width:130px"><?= h(($lang === 'en') ? 'Surveys' : 'استبيانات') ?></th>
          <th style="width:120px"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
          <th><?= h(($lang === 'en') ? 'Visual' : 'تمثيل') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($daily_trend as $r): ?>
        <?php
          $avg = (float)($r['avg_rate'] ?? 0);
          $w = (int)round(clamp01($avg / 5.0) * 100);
        ?>
        <tr>
          <td class="nowrap"><?= h($r['day'] ?? '') ?></td>
          <td class="nowrap"><span class="pill"><?= (int)($r['surveys_count'] ?? 0) ?></span></td>
          <td class="nowrap"><?= h($r['avg_rate'] ?? '0.00') ?></td>
          <td><div class="barwrap"><div class="bar" style="width:<?= $w ?>%"></div></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($daily_trend) === 0): ?>
        <tr><td colspan="4" class="muted"><?= h(($lang === 'en') ? 'No data' : 'لا توجد بيانات') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Average per Question' : 'متوسط كل سؤال') ?></h2>
    <table>
      <thead>
        <tr>
          <th style="width:70px">#</th>
          <th><?= h(($lang === 'en') ? 'Question' : 'السؤال') ?></th>
          <th style="width:90px"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
          <th style="width:90px"><?= h(($lang === 'en') ? 'Count' : 'العدد') ?></th>
          <th style="width:220px"><?= h(($lang === 'en') ? 'Chart' : 'الرسم') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($avg_per_question as $r): ?>
        <?php
          $avg = (float)($r['avg_rate'] ?? 0);
          $w = (int)round(clamp01($avg / 5.0) * 100);
          $cls = ($avg >= 4.2) ? 'good' : (($avg <= 2.8) ? 'bad' : 'warn');
          $questionText = ($lang === 'en')
              ? (string)($r['GCQ_TEXT_EN'] ?? '')
              : (string)($r['GCQ_TEXT_AR'] ?? '');
        ?>
        <tr>
          <td class="nowrap"><span class="pill"><?= (int)($r['GCQ_SORT_ORDER'] ?? 0) ?></span></td>
          <td><?= h($questionText) ?></td>
          <td class="nowrap"><span class="score <?= h($cls) ?>"><?= h($r['avg_rate'] ?? '0.00') ?></span></td>
          <td class="nowrap"><span class="pill"><?= (int)($r['answers_count'] ?? 0) ?></span></td>
          <td><div class="barwrap"><div class="bar" style="width:<?= $w ?>%"></div></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($avg_per_question) === 0): ?>
        <tr><td colspan="5" class="muted"><?= h(($lang === 'en') ? 'No data' : 'لا توجد بيانات') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'By Booking Source' : 'حسب مصدر الحجز') ?></h2>
    <table>
      <thead>
        <tr>
          <th style="width:160px"><?= h(($lang === 'en') ? 'Source' : 'المصدر') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Surveys' : 'استبيانات') ?></th>
          <th style="width:110px"><?= h(($lang === 'en') ? 'Answers' : 'إجابات') ?></th>
          <th style="width:90px"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
          <th><?= h(($lang === 'en') ? 'Visual' : 'تمثيل') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($by_booking_source as $r): ?>
        <?php
          $avg = (float)($r['avg_rate'] ?? 0);
          $w = (int)round(clamp01($avg / 5.0) * 100);
        ?>
        <tr>
          <td><span class="pill"><?= h($r['booking_source'] ?? 'UNKNOWN') ?></span></td>
          <td class="nowrap"><?= (int)($r['surveys_count'] ?? 0) ?></td>
          <td class="nowrap"><?= (int)($r['answers_count'] ?? 0) ?></td>
          <td class="nowrap"><?= h($r['avg_rate'] ?? '0.00') ?></td>
          <td><div class="barwrap"><div class="bar" style="width:<?= $w ?>%"></div></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($by_booking_source) === 0): ?>
        <tr><td colspan="5" class="muted"><?= h(($lang === 'en') ? 'No data' : 'لا توجد بيانات') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="pagebreak"></div>

  <div class="section">
    <h2><span class="dot"></span><?= h(($lang === 'en') ? 'Comments' : 'التعليقات') ?></h2>
    <table>
      <thead>
        <tr>
          <th style="width:80px">ID</th>
          <th style="width:160px"><?= h(($lang === 'en') ? 'Date' : 'التاريخ') ?></th>
          <th style="width:140px"><?= h(($lang === 'en') ? 'Event' : 'الحدث') ?></th>
          <th style="width:140px"><?= h(($lang === 'en') ? 'Source' : 'المصدر') ?></th>
          <th><?= h(($lang === 'en') ? 'Comment' : 'التعليق') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($comments as $c): ?>
        <tr>
          <td class="nowrap"><span class="pill"><?= (int)($c['GCS_ID'] ?? 0) ?></span></td>
          <td class="nowrap"><?= h($c['GCS_CREATED_AT'] ?? '') ?></td>
          <td class="nowrap"><?= h($c['GCS_EVENT_TYPE'] ?? '—') ?></td>
          <td class="nowrap"><?= h($c['GCS_BOOKING_SOURCE'] ?? '—') ?></td>
          <td class="comment"><?= h($c['GCS_COMMENT'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($comments) === 0): ?>
        <tr><td colspan="5" class="muted"><?= h(($lang === 'en') ? 'No comments' : 'لا توجد تعليقات') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>

    <div class="muted" style="margin-top:10px;font-size:11px">
      <?= h(($lang === 'en')
        ? 'Tip: Use Print → Save as PDF. Colors and charts are optimized for A4 printing.'
        : 'ملاحظة: استخدم طباعة ثم حفظ كـ PDF. الألوان والرسومات مُحسّنة للطباعة A4.') ?>
    </div>
  </div>

</div>
</body>
</html>
<?php

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}