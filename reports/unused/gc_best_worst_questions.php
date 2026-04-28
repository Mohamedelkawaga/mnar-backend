<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

function strv($v): string
{
    return trim((string)($v ?? ''));
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $hotel_id_q = (int)($_GET['hotel_id'] ?? 0);
    if ($hotel_id_q > 0 && $hotel_id_q !== $hotel_id) {
        json_fail('Access denied', 403);
    }

    $mode = strv($_GET['mode'] ?? 'best');
    $mode = ($mode === 'worst') ? 'worst' : 'best';

    $limit = (int)($_GET['limit'] ?? 5);
    if ($limit <= 0) {
        $limit = 5;
    }
    if ($limit > 50) {
        $limit = 50;
    }

    $min_answers = (int)($_GET['min_answers'] ?? 5);
    if ($min_answers < 0) {
        $min_answers = 0;
    }

    $from = strv($_GET['from'] ?? '');
    $to   = strv($_GET['to'] ?? '');
    $lang = strtolower(strv($_GET['lang'] ?? 'en'));
    $lang = ($lang === 'ar') ? 'ar' : 'en';

    $dateFilter = '';
    $params = [
        ':hid' => $hotel_id,
        ':min_answers' => $min_answers,
    ];

    if ($from !== '' && $to !== '') {
        $dateFilter = " AND s.GCS_CREATED_AT BETWEEN :from AND :to ";
        $params[':from'] = $from . ' 00:00:00';
        $params[':to']   = $to . ' 23:59:59';
    }

    $order = ($mode === 'worst') ? 'ASC' : 'DESC';

    $sql = "
        SELECT
          q.GCQ_ID,
          q.GCQ_TEXT_AR,
          q.GCQ_TEXT_EN,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_QUESTION_ID = q.GCQ_ID
        JOIN GC_SURVEYS s
          ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE s.GCS_HOTEL_ID = :hid
          $dateFilter
        GROUP BY q.GCQ_ID, q.GCQ_TEXT_AR, q.GCQ_TEXT_EN
        HAVING COUNT(a.GCA_ID) >= :min_answers
        ORDER BY avg_rate $order, q.GCQ_ID ASC
        LIMIT $limit
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($rows as &$row) {
        $row['GCQ_ID'] = isset($row['GCQ_ID']) ? (int)$row['GCQ_ID'] : 0;
        $row['answers_count'] = isset($row['answers_count']) ? (int)$row['answers_count'] : 0;
        $row['avg_rate'] = isset($row['avg_rate']) ? (string)$row['avg_rate'] : '0.00';
        $row['question_text'] = ($lang === 'ar')
            ? strv($row['GCQ_TEXT_AR'] ?? '')
            : strv($row['GCQ_TEXT_EN'] ?? '');
    }
    unset($row);

    json_ok([
        'mode' => $mode,
        'limit' => $limit,
        'min_answers' => $min_answers,
        'count' => count($rows),
        'items' => $rows,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}