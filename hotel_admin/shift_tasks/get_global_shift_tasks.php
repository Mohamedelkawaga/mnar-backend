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

$limit  = (int)($input['limit'] ?? 50);
$offset = (int)($input['offset'] ?? 0);

$dep_id      = (int)($input['dep_id'] ?? 0);
$position_id = (int)($input['position_id'] ?? 0);
$shift       = (string)($input['shift'] ?? ''); // AM / PM / NIGHT / GENERAL

if ($limit <= 0 || $limit > 200) $limit = 50;
if ($offset < 0) $offset = 0;

try {
    $sql = "
        SELECT
            t.task_id,
            t.dep_id,
            d.dep_name,
            t.position_id,
            p.position_name,
            t.shift,
            t.task_title,
            t.task_details,
            t.is_active,
            t.created_at
        FROM global_shift_tasks t
        LEFT JOIN departments d ON d.dep_id = t.dep_id
        LEFT JOIN positions p ON p.position_id = t.position_id
        WHERE t.is_active = 1
    ";

    if ($dep_id > 0)      $sql .= " AND t.dep_id = :dep_id ";
    if ($position_id > 0) $sql .= " AND t.position_id = :position_id ";
    if ($shift !== '')    $sql .= " AND t.shift = :shift ";

    $sql .= "
        ORDER BY d.dep_name ASC, p.position_name ASC, t.shift ASC, t.task_id ASC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);

    if ($dep_id > 0)      $stmt->bindValue(':dep_id', $dep_id, PDO::PARAM_INT);
    if ($position_id > 0) $stmt->bindValue(':position_id', $position_id, PDO::PARAM_INT);
    if ($shift !== '')    $stmt->bindValue(':shift', $shift, PDO::PARAM_STR);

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
    ], 'Global tasks retrieved successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}