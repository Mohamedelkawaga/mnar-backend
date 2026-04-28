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
    $payload = is_array($report_access['payload'] ?? null)
        ? $report_access['payload']
        : [];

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
    $stmt->execute($params);
    $dash = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
        'surveys_count' => 0,
        'answers_count' => 0,
        'overall_avg' => null,
    ];

    $best = $pdo->prepare("
        SELECT
          $qText AS question_text,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        JOIN GC_SURVEY_ANSWERS a ON a.GCA_QUESTION_ID = q.GCQ_ID
        JOIN GC_SURVEYS s ON s.GCS_ID = a.GCA_SURVEY_ID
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
        JOIN GC_SURVEY_ANSWERS a ON a.GCA_QUESTION_ID = q.GCQ_ID
        JOIN GC_SURVEYS s ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE s.GCS_HOTEL_ID = :hid
        $dateSql
        GROUP BY q.GCQ_ID, question_text
        ORDER BY avg_rate ASC, q.GCQ_ID ASC
        LIMIT 5
    ");
    $worst->execute($params);
    $worstRows = $worst->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $rangeText = ($from !== '' && $to !== '')
        ? (($lang === 'en') ? "From $from to $to" : "من $from إلى $to")
        : (($lang === 'en') ? "All time" : "كل الوقت");

    $dir  = ($lang === 'en') ? 'ltr' : 'rtl';
    $htmlLang = ($lang === 'en') ? 'en' : 'ar';

    $title = ($lang === 'en') ? 'Guest Feedback Report (Summary)' : 'تقرير آراء النزلاء (ملخص)';
    $lblHotel = ($lang === 'en') ? 'Hotel' : 'الفندق';
    $lblRange = ($lang === 'en') ? 'Range' : 'الفترة';
    $lblSurveys = ($lang === 'en') ? 'Surveys' : 'عدد الاستبيانات';
    $lblAnswers = ($lang === 'en') ? 'Answers' : 'عدد الإجابات';
    $lblAvg = ($lang === 'en') ? 'Overall Avg' : 'المتوسط العام';
    $lblTop = ($lang === 'en') ? 'Top 5 Questions' : 'أفضل 5 أسئلة';
    $lblBottom = ($lang === 'en') ? 'Bottom 5 Questions' : 'أسوأ 5 أسئلة';
    $lblQuestion = ($lang === 'en') ? 'Question' : 'السؤال';
    $lblRate = ($lang === 'en') ? 'Avg Rate' : 'متوسط التقييم';
    $lblCnt = ($lang === 'en') ? 'Count' : 'العدد';
?>
<!doctype html>
<html lang="<?= h($htmlLang) ?>" dir="<?= h($dir) ?>">
<head>
  <meta charset="utf-8">
  <title><?= h($title) ?></title>
  <style>
    :root{--ink:#111827;--muted:#6b7280;--line:#e5e7eb;--card:#ffffff;--bg:#f9fafb;}
    *{box-sizing:border-box}
    body{margin:0;background:var(--bg);color:var(--ink);font-family:Arial, sans-serif}
    .page{padding:28px}
    .header{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;margin-bottom:14px}
    .h1{font-size:22px;font-weight:700;margin:0}
    .meta{color:var(--muted);font-size:12px;line-height:1.6;text-align:end}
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
    .badge{display:inline-block;border:1px solid var(--line);border-radius:999px;padding:2px 8px;font-size:11px;color:var(--muted)}
    .footer{margin-top:14px;color:var(--muted);font-size:11px}
    @media print{
      body{background:#fff}
      .page{padding:12mm}
      .card,.section{break-inside:avoid}
    }
  </style>
</head>
<body>
<div class="page">
  <div class="header">
    <div>
      <div class="h1"><?= h($title) ?></div>
      <div class="badge"><?= h($lblHotel) ?>: <?= h($hotelName) ?> &nbsp; • &nbsp; <?= h($lblRange) ?>: <?= h($rangeText) ?></div>
    </div>
    <div class="meta">
      <?= h(($lang === 'en') ? 'Generated' : 'تاريخ الإنشاء') ?>:
      <?= h(date('Y-m-d H:i')) ?>
    </div>
  </div>

  <div class="grid">
    <div class="card">
      <div class="kpi-title"><?= h($lblSurveys) ?></div>
      <div class="kpi-val"><?= (int)($dash['surveys_count'] ?? 0) ?></div>
    </div>
    <div class="card">
      <div class="kpi-title"><?= h($lblAnswers) ?></div>
      <div class="kpi-val"><?= (int)($dash['answers_count'] ?? 0) ?></div>
    </div>
    <div class="card">
      <div class="kpi-title"><?= h($lblAvg) ?></div>
      <div class="kpi-val"><?= h((string)($dash['overall_avg'] ?? '—')) ?></div>
    </div>
  </div>

  <div class="section">
    <h2><?= h($lblTop) ?></h2>
    <table>
      <thead>
        <tr>
          <th style="width:65%"><?= h($lblQuestion) ?></th>
          <th><?= h($lblRate) ?></th>
          <th><?= h($lblCnt) ?></th>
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
        <tr><td colspan="3"><?= h(($lang==='en') ? 'No data' : 'لا توجد بيانات') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="section">
    <h2><?= h($lblBottom) ?></h2>
    <table>
      <thead>
        <tr>
          <th style="width:65%"><?= h($lblQuestion) ?></th>
          <th><?= h($lblRate) ?></th>
          <th><?= h($lblCnt) ?></th>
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
        <tr><td colspan="3"><?= h(($lang==='en') ? 'No data' : 'لا توجد بيانات') ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="footer">
    <?= h(($lang==='en')
        ? 'Tip: Use Print → Save as PDF. This layout is optimized for A4.'
        : 'ملاحظة: استخدم طباعة ثم حفظ كـ PDF. التصميم مُحسّن لصفحة A4.') ?>
  </div>
</div>
</body>
</html>
<?php

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}