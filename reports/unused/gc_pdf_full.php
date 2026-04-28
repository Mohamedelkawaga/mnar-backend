<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function strv($v): string
{
    return trim((string)($v ?? ''));
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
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

    $from = strv($payload['from'] ?? '');
    $to   = strv($payload['to'] ?? '');

    $dateSql = '';
    $params = [':hid' => $hotel_id];
    if ($from !== '' && $to !== '') {
        $dateSql = " AND s.GCS_CREATED_AT BETWEEN :from AND :to ";
        $params[':from'] = $from . ' 00:00:00';
        $params[':to']   = $to . ' 23:59:59';
    }

    $qText = ($lang === 'en') ? "q.GCQ_TEXT_EN" : "q.GCQ_TEXT_AR";

    $stmt = $pdo->prepare("
        SELECT
          COUNT(DISTINCT s.GCS_ID) AS surveys_count,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS overall_avg
        FROM GC_SURVEYS s
        LEFT JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_SURVEY_ID = s.GCS_ID
        WHERE s.GCS_HOTEL_ID = :hid
        $dateSql
    ");
    $stmt->execute($params);
    $dash = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
        'surveys_count' => 0,
        'answers_count' => 0,
        'overall_avg'   => null,
    ];

    $stmt = $pdo->prepare("
        SELECT
          q.GCQ_ID,
          $qText AS question_text,
          q.GCQ_SORT_ORDER,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        LEFT JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_QUESTION_ID = q.GCQ_ID
        LEFT JOIN GC_SURVEYS s
          ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE q.GCQ_IS_ACTIVE = 1
          AND s.GCS_HOTEL_ID = :hid
          $dateSql
        GROUP BY q.GCQ_ID, question_text, q.GCQ_SORT_ORDER
        ORDER BY q.GCQ_SORT_ORDER ASC, q.GCQ_ID ASC
    ");
    $stmt->execute($params);
    $avgQuestions = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $best = $pdo->prepare("
        SELECT
          $qText AS question_text,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_QUESTION_ID = q.GCQ_ID
        JOIN GC_SURVEYS s
          ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE s.GCS_HOTEL_ID = :hid
          $dateSql
        GROUP BY q.GCQ_ID, question_text
        ORDER BY avg_rate DESC, q.GCQ_ID ASC
        LIMIT 5
    ");
    $best->execute($params);
    $bestRows = $best->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $worst = $pdo->prepare("
        SELECT
          $qText AS question_text,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_QUESTION_ID = q.GCQ_ID
        JOIN GC_SURVEYS s
          ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE s.GCS_HOTEL_ID = :hid
          $dateSql
        GROUP BY q.GCQ_ID, question_text
        ORDER BY avg_rate ASC, q.GCQ_ID ASC
        LIMIT 5
    ");
    $worst->execute($params);
    $worstRows = $worst->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT
          s.GCS_BOOKING_SOURCE,
          COUNT(DISTINCT s.GCS_ID) AS surveys_count,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_SURVEYS s
        LEFT JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_SURVEY_ID = s.GCS_ID
        WHERE s.GCS_HOTEL_ID = :hid
          $dateSql
        GROUP BY s.GCS_BOOKING_SOURCE
        ORDER BY surveys_count DESC, s.GCS_BOOKING_SOURCE ASC
    ");
    $stmt->execute($params);
    $bySource = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT
          DATE(s.GCS_CREATED_AT) AS day,
          COUNT(DISTINCT s.GCS_ID) AS surveys_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_SURVEYS s
        LEFT JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_SURVEY_ID = s.GCS_ID
        WHERE s.GCS_HOTEL_ID = :hid
          $dateSql
        GROUP BY DATE(s.GCS_CREATED_AT)
        ORDER BY day ASC
    ");
    $stmt->execute($params);
    $dailyTrend = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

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
        ORDER BY s.GCS_CREATED_AT DESC, s.GCS_ID DESC
    ");
    $stmt->execute($params);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $rangeText = ($from !== '' && $to !== '')
        ? (($lang === 'en') ? "From $from to $to" : "من $from إلى $to")
        : (($lang === 'en') ? "All time" : "كل الوقت");

    $dir  = ($lang === 'en') ? 'ltr' : 'rtl';
    $htmlLang = ($lang === 'en') ? 'en' : 'ar';

    $title = ($lang === 'en') ? 'Guest Feedback Report (Full)' : 'تقرير آراء النزلاء (كامل)';
    $lblHotel = ($lang === 'en') ? 'Hotel' : 'الفندق';
    $lblRange = ($lang === 'en') ? 'Range' : 'الفترة';
    $lblDash = ($lang === 'en') ? 'Overview' : 'ملخص';
    $lblAvgQ = ($lang === 'en') ? 'Average per Question' : 'متوسط كل سؤال';
    $lblTop = ($lang === 'en') ? 'Top 5 Questions' : 'أفضل 5 أسئلة';
    $lblBottom = ($lang === 'en') ? 'Bottom 5 Questions' : 'أسوأ 5 أسئلة';
    $lblBySrc = ($lang === 'en') ? 'By Booking Source' : 'حسب مصدر الحجز';
    $lblTrend = ($lang === 'en') ? 'Daily Trend' : 'الاتجاه اليومي';
    $lblComments = ($lang === 'en') ? 'Comments' : 'التعليقات';
    $lblGenerated = ($lang === 'en') ? 'Generated' : 'تاريخ الإنشاء';
    $lblNoData = ($lang === 'en') ? 'No data' : 'لا توجد بيانات';
    $lblNoComments = ($lang === 'en') ? 'No comments' : 'لا توجد تعليقات';
    $footerText = ($lang === 'en')
        ? 'Use Print → Save as PDF. Layout optimized for A4.'
        : 'استخدم طباعة ثم حفظ كـ PDF. التصميم مُحسّن لصفحة A4.';
?>
<!doctype html>
<html lang="<?= h($htmlLang) ?>" dir="<?= h($dir) ?>">
<head>
  <meta charset="utf-8">
  <title><?= h($title) ?></title>
  <style>
    :root{--ink:#111827;--muted:#6b7280;--line:#e5e7eb;--card:#ffffff;--bg:#f9fafb;}
    *{box-sizing:border-box}
    body{margin:0;background:var(--bg);color:var(--ink);font-family:Arial,sans-serif}
    .page{padding:28px}
    .header{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;margin-bottom:14px}
    .h1{font-size:22px;font-weight:700;margin:0}
    .meta{color:var(--muted);font-size:12px;line-height:1.6;text-align:end}
    .badge{display:inline-block;border:1px solid var(--line);border-radius:999px;padding:2px 8px;font-size:11px;color:var(--muted)}
    .grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:14px 0 18px}
    .card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:14px}
    .kpi-title{color:var(--muted);font-size:12px;margin-bottom:6px}
    .kpi-val{font-size:22px;font-weight:700}
    .section{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:14px;margin-top:12px}
    .section h2{font-size:14px;margin:0 0 10px}
    table{width:100%;border-collapse:collapse}
    th,td{border-bottom:1px solid var(--line);padding:10px 8px;font-size:12px;vertical-align:top}
    th{color:var(--muted);font-weight:700;text-align:start}
    tr:last-child td{border-bottom:none}
    .split{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .nowrap{white-space:nowrap}
    .small{font-size:11px;color:var(--muted)}
    .comment{white-space:pre-wrap;line-height:1.5}
    .footer{margin-top:14px;color:var(--muted);font-size:11px}
    @media print{
      body{background:#fff}
      .page{padding:12mm}
      .card,.section{break-inside:avoid}
      .section{page-break-inside:avoid}
    }
  </style>
</head>
<body>
<div class="page">
  <div class="header">
    <div>
      <div class="h1"><?= h($title) ?></div>
      <div class="badge"><?= h($lblHotel) ?>: <?= (int)$hotel_id ?> &nbsp; • &nbsp; <?= h($lblRange) ?>: <?= h($rangeText) ?></div>
    </div>
    <div class="meta">
      <?= h($lblGenerated) ?>: <?= h(date('Y-m-d H:i')) ?>
    </div>
  </div>

  <div class="section">
    <h2><?= h($lblDash) ?></h2>
    <div class="grid">
      <div class="card">
        <div class="kpi-title"><?= h(($lang === 'en') ? 'Surveys' : 'عدد الاستبيانات') ?></div>
        <div class="kpi-val"><?= (int)($dash['surveys_count'] ?? 0) ?></div>
      </div>
      <div class="card">
        <div class="kpi-title"><?= h(($lang === 'en') ? 'Answers' : 'عدد الإجابات') ?></div>
        <div class="kpi-val"><?= (int)($dash['answers_count'] ?? 0) ?></div>
      </div>
      <div class="card">
        <div class="kpi-title"><?= h(($lang === 'en') ? 'Overall Avg' : 'المتوسط العام') ?></div>
        <div class="kpi-val"><?= h((string)($dash['overall_avg'] ?? '—')) ?></div>
      </div>
    </div>

    <div class="split">
      <div class="section" style="margin-top:0">
        <h2><?= h($lblTop) ?></h2>
        <table>
          <thead>
            <tr>
              <th><?= h(($lang === 'en') ? 'Question' : 'السؤال') ?></th>
              <th class="nowrap"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
              <th class="nowrap"><?= h(($lang === 'en') ? 'Count' : 'العدد') ?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($bestRows as $r): ?>
            <tr>
              <td><?= h((string)($r['question_text'] ?? '')) ?></td>
              <td><?= h((string)($r['avg_rate'] ?? '0.00')) ?></td>
              <td><?= (int)($r['answers_count'] ?? 0) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (count($bestRows) === 0): ?>
            <tr><td colspan="3"><?= h($lblNoData) ?></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="section" style="margin-top:0">
        <h2><?= h($lblBottom) ?></h2>
        <table>
          <thead>
            <tr>
              <th><?= h(($lang === 'en') ? 'Question' : 'السؤال') ?></th>
              <th class="nowrap"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
              <th class="nowrap"><?= h(($lang === 'en') ? 'Count' : 'العدد') ?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($worstRows as $r): ?>
            <tr>
              <td><?= h((string)($r['question_text'] ?? '')) ?></td>
              <td><?= h((string)($r['avg_rate'] ?? '0.00')) ?></td>
              <td><?= (int)($r['answers_count'] ?? 0) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (count($worstRows) === 0): ?>
            <tr><td colspan="3"><?= h($lblNoData) ?></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="section">
    <h2><?= h($lblAvgQ) ?></h2>
    <table>
      <thead>
        <tr>
          <th class="nowrap">#</th>
          <th><?= h(($lang === 'en') ? 'Question' : 'السؤال') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Count' : 'العدد') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($avgQuestions as $r): ?>
        <tr>
          <td class="nowrap"><?= (int)($r['GCQ_SORT_ORDER'] ?? 0) ?></td>
          <td><?= h((string)($r['question_text'] ?? '')) ?></td>
          <td class="nowrap"><?= h((string)($r['avg_rate'] ?? '0.00')) ?></td>
          <td class="nowrap"><?= (int)($r['answers_count'] ?? 0) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($avgQuestions) === 0): ?>
        <tr><td colspan="4"><?= h($lblNoData) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="section">
    <h2><?= h($lblBySrc) ?></h2>
    <table>
      <thead>
        <tr>
          <th><?= h(($lang === 'en') ? 'Source' : 'المصدر') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Surveys' : 'استبيانات') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Answers' : 'إجابات') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($bySource as $r): ?>
        <tr>
          <td><?= h((string)($r['GCS_BOOKING_SOURCE'] ?? '—')) ?></td>
          <td class="nowrap"><?= (int)($r['surveys_count'] ?? 0) ?></td>
          <td class="nowrap"><?= (int)($r['answers_count'] ?? 0) ?></td>
          <td class="nowrap"><?= h((string)($r['avg_rate'] ?? '0.00')) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($bySource) === 0): ?>
        <tr><td colspan="4"><?= h($lblNoData) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="section">
    <h2><?= h($lblTrend) ?></h2>
    <table>
      <thead>
        <tr>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Day' : 'اليوم') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Surveys' : 'استبيانات') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Avg' : 'متوسط') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($dailyTrend as $r): ?>
        <tr>
          <td class="nowrap"><?= h((string)($r['day'] ?? '')) ?></td>
          <td class="nowrap"><?= (int)($r['surveys_count'] ?? 0) ?></td>
          <td class="nowrap"><?= h((string)($r['avg_rate'] ?? '0.00')) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($dailyTrend) === 0): ?>
        <tr><td colspan="3"><?= h($lblNoData) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    <div class="small"><?= h(($lang === 'en') ? 'Tip: for long periods, consider filtering by month.' : 'ملاحظة: للفترات الطويلة يُفضّل فلترة بالشهر.') ?></div>
  </div>

  <div class="section">
    <h2><?= h($lblComments) ?></h2>
    <table>
      <thead>
        <tr>
          <th class="nowrap">ID</th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Date' : 'التاريخ') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Event' : 'الحدث') ?></th>
          <th class="nowrap"><?= h(($lang === 'en') ? 'Source' : 'المصدر') ?></th>
          <th><?= h(($lang === 'en') ? 'Comment' : 'التعليق') ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($comments as $c): ?>
        <tr>
          <td class="nowrap"><?= (int)($c['GCS_ID'] ?? 0) ?></td>
          <td class="nowrap"><?= h((string)($c['GCS_CREATED_AT'] ?? '')) ?></td>
          <td class="nowrap"><?= h((string)($c['GCS_EVENT_TYPE'] ?? '—')) ?></td>
          <td class="nowrap"><?= h((string)($c['GCS_BOOKING_SOURCE'] ?? '—')) ?></td>
          <td class="comment"><?= h((string)($c['GCS_COMMENT'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($comments) === 0): ?>
        <tr><td colspan="5"><?= h($lblNoComments) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="footer"><?= h($footerText) ?></div>
</div>
</body>
</html>
<?php

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}