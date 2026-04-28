<?php
declare(strict_types=1);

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

    $type = strv($_GET['type'] ?? 'avg_per_question');
    $allowed = ['avg_per_question', 'comments', 'daily_trend', 'by_booking_source'];
    if (!in_array($type, $allowed, true)) {
        json_fail('Invalid type', 400);
    }

    $from = strv($_GET['from'] ?? '');
    $to   = strv($_GET['to'] ?? '');

    $dateSql = '';
    $params = [':hid' => $hotel_id];
    if ($from !== '' && $to !== '') {
        $dateSql = " AND s.GCS_CREATED_AT BETWEEN :from AND :to ";
        $params[':from'] = $from . ' 00:00:00';
        $params[':to']   = $to . ' 23:59:59';
    }

    if ($type === 'avg_per_question') {
        $sql = "
            SELECT
              q.GCQ_ID,
              q.GCQ_TEXT_AR,
              q.GCQ_TEXT_EN,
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
            GROUP BY q.GCQ_ID, q.GCQ_TEXT_AR, q.GCQ_TEXT_EN, q.GCQ_SORT_ORDER
            ORDER BY q.GCQ_SORT_ORDER ASC, q.GCQ_ID ASC
        ";
        $headers = ['GCQ_ID', 'TEXT_AR', 'TEXT_EN', 'SORT_ORDER', 'ANSWERS_COUNT', 'AVG_RATE'];
    } elseif ($type === 'comments') {
        $sql = "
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
        ";
        $headers = ['GCS_ID', 'CREATED_AT', 'EVENT_TYPE', 'BOOKING_SOURCE', 'CONFIRMATION_ID', 'COMMENT'];
    } elseif ($type === 'daily_trend') {
        $sql = "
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
        ";
        $headers = ['DAY', 'SURVEYS_COUNT', 'AVG_RATE'];
    } else {
        $sql = "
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
            ORDER BY surveys_count DESC
        ";
        $headers = ['BOOKING_SOURCE', 'SURVEYS_COUNT', 'ANSWERS_COUNT', 'AVG_RATE'];
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $filename = "gc_export_{$type}.csv";
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);

    foreach ($rows as $r) {
        $line = [];

        foreach ($headers as $h) {
            $key = $h;

            if ($type === 'avg_per_question') {
                $map = [
                    'GCQ_ID'        => 'GCQ_ID',
                    'TEXT_AR'       => 'GCQ_TEXT_AR',
                    'TEXT_EN'       => 'GCQ_TEXT_EN',
                    'SORT_ORDER'    => 'GCQ_SORT_ORDER',
                    'ANSWERS_COUNT' => 'answers_count',
                    'AVG_RATE'      => 'avg_rate',
                ];
                $key = $map[$h];
            } elseif ($type === 'comments') {
                $map = [
                    'GCS_ID'          => 'GCS_ID',
                    'CREATED_AT'      => 'GCS_CREATED_AT',
                    'EVENT_TYPE'      => 'GCS_EVENT_TYPE',
                    'BOOKING_SOURCE'  => 'GCS_BOOKING_SOURCE',
                    'CONFIRMATION_ID' => 'GCS_CONFIRMATION_ID',
                    'COMMENT'         => 'GCS_COMMENT',
                ];
                $key = $map[$h];
            } elseif ($type === 'daily_trend') {
                $map = [
                    'DAY'           => 'day',
                    'SURVEYS_COUNT' => 'surveys_count',
                    'AVG_RATE'      => 'avg_rate',
                ];
                $key = $map[$h];
            } elseif ($type === 'by_booking_source') {
                $map = [
                    'BOOKING_SOURCE' => 'GCS_BOOKING_SOURCE',
                    'SURVEYS_COUNT'  => 'surveys_count',
                    'ANSWERS_COUNT'  => 'answers_count',
                    'AVG_RATE'       => 'avg_rate',
                ];
                $key = $map[$h];
            }

            $line[] = $r[$key] ?? '';
        }

        fputcsv($out, $line);
    }

    fclose($out);
    exit;

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}