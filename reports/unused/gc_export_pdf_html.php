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

    $qText = ($lang === 'ar') ? 'q.GCQ_TEXT_AR' : 'q.GCQ_TEXT_EN';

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
    $dash = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $best = $pdo->prepare("
        SELECT
          $qText AS question_text,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate,
          COUNT(*) AS answers_count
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
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate,
          COUNT(*) AS answers_count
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

    $title = ($lang === 'en') ? 'Guest Comments Report' : 'تقرير تقييم النزلاء';
    $summaryTitle = ($lang === 'en') ? 'Summary' : 'ملخص';
    $bestTitle = ($lang === 'en') ? 'Top 5 Questions' : 'أفضل 5 أسئلة';
    $worstTitle = ($lang === 'en') ? 'Bottom 5 Questions' : 'أسوأ 5 أسئلة';
    $hotelLabel = ($lang === 'en') ? 'Hotel ID' : 'رقم الفندق';
    $rangeLabel = ($lang === 'en') ? 'Range' : 'الفترة';
    $allTimeText = ($lang === 'en') ? 'All time' : 'كل الوقت';
    $fromToText = ($lang === 'en')
        ? ("From $from to $to")
        : ("من $from إلى $to");

    $surveysLabel = ($lang === 'en') ? 'Surveys Count' : 'عدد الاستبيانات';
    $answersLabel = ($lang === 'en') ? 'Answers Count' : 'عدد الإجابات';
    $avgLabel = ($lang === 'en') ? 'Overall Average' : 'المتوسط العام';

    $questionLabel = ($lang === 'en') ? 'Question' : 'السؤال';
    $questionAvgLabel = ($lang === 'en') ? 'Average' : 'المتوسط';
    $questionAnswersLabel = ($lang === 'en') ? 'Answers Count' : 'عدد الإجابات';

    $printHint = ($lang === 'en')
        ? 'Print this page, then choose Save as PDF.'
        : 'اطبع هذه الصفحة ثم اختر Save as PDF.';

    $rangeText = ($from !== '' && $to !== '') ? $fromToText : $allTimeText;
?>
<!doctype html>
<html lang="<?= h($lang) ?>" dir="<?= $lang === 'en' ? 'ltr' : 'rtl' ?>">
<head>
  <meta charset="utf-8">
  <title><?= h($title) ?></title>
  <style>
    body{font-family:Arial,sans-serif;margin:20px}
    h1,h2{margin:0 0 10px}
    .box{border:1px solid #ddd;padding:12px;border-radius:8px;margin-bottom:12px}
    table{width:100%;border-collapse:collapse;margin-top:8px}
    th,td{border:1px solid #ddd;padding:8px;font-size:14px}
    th{background:#f5f5f5}
    .muted{color:#666}
  </style>
</head>
<body>
  <h1><?= h($title) ?></h1>
  <div class="muted">
    <?= h($hotelLabel) ?>: <?= h((string)$hotel_id) ?>
    — <?= h($rangeLabel) ?>: <?= h($rangeText) ?>
  </div>

  <div class="box">
    <h2><?= h($summaryTitle) ?></h2>
    <table>
      <tr>
        <th><?= h($surveysLabel) ?></th>
        <th><?= h($answersLabel) ?></th>
        <th><?= h($avgLabel) ?></th>
      </tr>
      <tr>
        <td><?= h((string)($dash['surveys_count'] ?? 0)) ?></td>
        <td><?= h((string)($dash['answers_count'] ?? 0)) ?></td>
        <td><?= h((string)($dash['overall_avg'] ?? 0)) ?></td>
      </tr>
    </table>
  </div>

  <div class="box">
    <h2><?= h($bestTitle) ?></h2>
    <table>
      <tr>
        <th><?= h($questionLabel) ?></th>
        <th><?= h($questionAvgLabel) ?></th>
        <th><?= h($questionAnswersLabel) ?></th>
      </tr>
      <?php foreach ($bestRows as $r): ?>
        <tr>
          <td><?= h($r['question_text'] ?? '') ?></td>
          <td><?= h((string)($r['avg_rate'] ?? '0.00')) ?></td>
          <td><?= h((string)($r['answers_count'] ?? 0)) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($bestRows) === 0): ?>
        <tr>
          <td colspan="3"><?= h($lang === 'en' ? 'No data' : 'لا توجد بيانات') ?></td>
        </tr>
      <?php endif; ?>
    </table>
  </div>

  <div class="box">
    <h2><?= h($worstTitle) ?></h2>
    <table>
      <tr>
        <th><?= h($questionLabel) ?></th>
        <th><?= h($questionAvgLabel) ?></th>
        <th><?= h($questionAnswersLabel) ?></th>
      </tr>
      <?php foreach ($worstRows as $r): ?>
        <tr>
          <td><?= h($r['question_text'] ?? '') ?></td>
          <td><?= h((string)($r['avg_rate'] ?? '0.00')) ?></td>
          <td><?= h((string)($r['answers_count'] ?? 0)) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (count($worstRows) === 0): ?>
        <tr>
          <td colspan="3"><?= h($lang === 'en' ? 'No data' : 'لا توجد بيانات') ?></td>
        </tr>
      <?php endif; ?>
    </table>
  </div>

  <div class="muted"><?= h($printHint) ?></div>
</body>
</html>
<?php
} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}