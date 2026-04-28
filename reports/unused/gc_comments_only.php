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

    $limit  = (int)($_GET['limit'] ?? 200);
    $offset = (int)($_GET['offset'] ?? 0);

    if ($limit <= 0 || $limit > 500) {
        $limit = 200;
    }
    if ($offset < 0) {
        $offset = 0;
    }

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

    $countSql = "SELECT COUNT(*) AS c FROM GC_SURVEYS s WHERE $whereSql";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)($countStmt->fetchColumn() ?: 0);

    $sql = "
        SELECT
          s.GCS_ID,
          s.GCS_CREATED_AT,
          s.GCS_EVENT_TYPE,
          s.GCS_BOOKING_SOURCE,
          s.GCS_CONFIRMATION_ID,
          s.GCS_ROOM_ID,
          r.room_no,
          s.GCS_GUEST_NAME,
          s.GCS_COMMENT
        FROM GC_SURVEYS s
        LEFT JOIN rooms r
          ON r.room_id = s.GCS_ROOM_ID
        WHERE $whereSql
        ORDER BY s.GCS_CREATED_AT DESC, s.GCS_ID DESC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($items as &$item) {
        $item['GCS_ID'] = isset($item['GCS_ID']) ? (int)$item['GCS_ID'] : 0;
        $item['GCS_ROOM_ID'] = isset($item['GCS_ROOM_ID']) && $item['GCS_ROOM_ID'] !== null
            ? (int)$item['GCS_ROOM_ID']
            : null;
        $item['GCS_CREATED_AT'] = $item['GCS_CREATED_AT'] ?? null;
        $item['GCS_EVENT_TYPE'] = strv($item['GCS_EVENT_TYPE'] ?? '');
        $item['GCS_BOOKING_SOURCE'] = strv($item['GCS_BOOKING_SOURCE'] ?? '');
        $item['GCS_CONFIRMATION_ID'] = strv($item['GCS_CONFIRMATION_ID'] ?? '');
        $item['room_no'] = strv($item['room_no'] ?? '');
        $item['GCS_GUEST_NAME'] = strv($item['GCS_GUEST_NAME'] ?? '');
        $item['GCS_COMMENT'] = strv($item['GCS_COMMENT'] ?? '');
    }
    unset($item);

    json_ok([
        'count' => $total,
        'limit' => $limit,
        'offset' => $offset,
        'items' => $items,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}