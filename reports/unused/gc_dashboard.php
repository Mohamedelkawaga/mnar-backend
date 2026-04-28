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

    $from = strv($_GET['from'] ?? '');
    $to   = strv($_GET['to'] ?? '');

    $where = " WHERE s.GCS_HOTEL_ID = :hid ";
    $params = [
        ':hid' => $hotel_id,
    ];

    if ($from !== '' && $to !== '') {
        $where .= " AND s.GCS_CREATED_AT BETWEEN :from AND :to ";
        $params[':from'] = $from . ' 00:00:00';
        $params[':to']   = $to . ' 23:59:59';
    }

    $sql = "
        SELECT
          COUNT(DISTINCT s.GCS_ID) AS surveys_count,
          COUNT(a.GCA_ID) AS answers_count,
          ROUND(AVG(a.GCA_RATE), 2) AS overall_avg
        FROM GC_SURVEYS s
        LEFT JOIN GC_SURVEY_ANSWERS a
          ON a.GCA_SURVEY_ID = s.GCS_ID
        $where
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $data = [
        'surveys_count' => isset($row['surveys_count']) ? (int)$row['surveys_count'] : 0,
        'answers_count' => isset($row['answers_count']) ? (int)$row['answers_count'] : 0,
        'overall_avg'   => isset($row['overall_avg']) && $row['overall_avg'] !== null
            ? (string)$row['overall_avg']
            : '0.00',
    ];

    json_ok($data, 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}