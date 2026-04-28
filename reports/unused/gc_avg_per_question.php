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

    $lang = strtolower(strv($_GET['lang'] ?? 'en'));
    $lang = ($lang === 'ar') ? 'ar' : 'en';

    $hotel_id_q = (int)($_GET['hotel_id'] ?? 0);
    if ($hotel_id_q > 0 && $hotel_id_q !== $hotel_id) {
        json_fail('Access denied', 403);
    }

    $booking_source  = strv($_GET['booking_source'] ?? '');
    $confirmation_id = strv($_GET['confirmation_id'] ?? '');
    $from            = strv($_GET['from'] ?? '');
    $to              = strv($_GET['to'] ?? '');

    $qText = ($lang === 'ar') ? 'q.GCQ_TEXT_AR' : 'q.GCQ_TEXT_EN';

    $where = ["s.GCS_HOTEL_ID = :hid"];
    $params = [
        ':hid' => $hotel_id,
    ];

    if ($booking_source !== '') {
        $where[] = "s.GCS_BOOKING_SOURCE = :bs";
        $params[':bs'] = $booking_source;
    }

    if ($confirmation_id !== '') {
        $where[] = "s.GCS_CONFIRMATION_ID = :cid";
        $params[':cid'] = $confirmation_id;
    }

    if ($from !== '') {
        $where[] = "s.GCS_CREATED_AT >= :from";
        $params[':from'] = $from . ' 00:00:00';
    }

    if ($to !== '') {
        $where[] = "s.GCS_CREATED_AT <= :to";
        $params[':to'] = $to . ' 23:59:59';
    }

    $whereSql = implode(' AND ', $where);

    $sql = "
        SELECT
            q.GCQ_ID,
            $qText AS question_text,
            q.GCQ_SORT_ORDER,
            COUNT(a.GCA_RATE) AS answers_count,
            FORMAT(AVG(a.GCA_RATE), 2) AS avg_rate
        FROM GC_QUESTIONS q
        JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_QUESTION_ID = q.GCQ_ID
        JOIN GC_SURVEYS s
          ON s.GCS_ID = a.GCA_SURVEY_ID
        WHERE $whereSql
        GROUP BY q.GCQ_ID, question_text, q.GCQ_SORT_ORDER
        ORDER BY q.GCQ_SORT_ORDER ASC, q.GCQ_ID ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($items as &$item) {
        $item['GCQ_ID'] = isset($item['GCQ_ID']) ? (int)$item['GCQ_ID'] : 0;
        $item['GCQ_SORT_ORDER'] = isset($item['GCQ_SORT_ORDER']) ? (int)$item['GCQ_SORT_ORDER'] : 0;
        $item['answers_count'] = isset($item['answers_count']) ? (int)$item['answers_count'] : 0;
        $item['avg_rate'] = isset($item['avg_rate']) ? (string)$item['avg_rate'] : '0.00';
    }
    unset($item);

    json_ok([
        'count' => count($items),
        'items' => $items,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}