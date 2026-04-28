<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

ini_set('display_errors', '0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    json_fail('Method not allowed');
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    json_fail('Invalid JSON body');
}

$current_user_id  = (int)($auth_user['user_id'] ?? 0);
$current_hotel_id = (int)($auth_user['hotel_id'] ?? 0);
$current_role     = (string)($auth_user['role'] ?? '');

if ($current_user_id <= 0 || $current_hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
}

if ($current_role !== 'HOTEL_ADMIN') {
    http_response_code(403);
    json_fail('Forbidden');
}

$limit  = (int)($input['limit'] ?? 100);
$offset = (int)($input['offset'] ?? 0);

$dep_id      = (int)($input['dep_id'] ?? 0);
$position_id = (int)($input['position_id'] ?? 0);
$shift       = (string)($input['shift'] ?? '');     // AM/PM/NIGHT/GENERAL
$is_active   = $input['is_active'] ?? null;         // null => all, 0/1 => filter

if ($limit <= 0 || $limit > 300) $limit = 100;
if ($offset < 0) $offset = 0;

try {
    $sql = "
        SELECT
            ht.hotel_task_id,
            ht.hotel_id,
            ht.dep_id,
            d.dep_name,
            ht.position_id,
            p.position_name,
            ht.shift,
            ht.task_title,
            ht.task_details,
            ht.is_active,
            ht.sort_order,
            ht.created_by,
            ht.created_at,
            ht.updated_by,
            ht.updated_at
        FROM hotel_shift_tasks ht
        LEFT JOIN departments d ON d.dep_id = ht.dep_id
        LEFT JOIN positions p ON p.position_id = ht.position_id
        WHERE ht.hotel_id = :hotel_id
    ";

    if ($dep_id > 0)      $sql .= " AND ht.dep_id = :dep_id ";
    if ($position_id > 0) $sql .= " AND ht.position_id = :position_id ";
    if ($shift !== '')    $sql .= " AND ht.shift = :shift ";

    if ($is_active !== null) {
        $sql .= " AND ht.is_active = :is_active ";
    }

    $sql .= "
        ORDER BY ht.is_active DESC, ht.shift ASC, ht.sort_order ASC, ht.hotel_task_id ASC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->bindValue(':hotel_id', $current_hotel_id, PDO::PARAM_INT);

    if ($dep_id > 0)      $stmt->bindValue(':dep_id', $dep_id, PDO::PARAM_INT);
    if ($position_id > 0) $stmt->bindValue(':position_id', $position_id, PDO::PARAM_INT);
    if ($shift !== '')    $stmt->bindValue(':shift', $shift, PDO::PARAM_STR);

    if ($is_active !== null) {
        $ia = ((int)$is_active) === 1 ? 1 : 0;
        $stmt->bindValue(':is_active', $ia, PDO::PARAM_INT);
    }

    $stmt->bindValue(':lim', $limit + 1, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $has_more = count($rows) > $limit;
    if ($has_more) array_pop($rows);

    json_ok([
        'items' => $rows,
        'limit' => $limit,
        'offset' => $offset,
        'has_more' => $has_more,
    ], 'Hotel tasks retrieved successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}