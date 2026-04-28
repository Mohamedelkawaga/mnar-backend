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

$limit  = (int)($input['limit'] ?? 50);
$offset = (int)($input['offset'] ?? 0);

// Optional filters (safe, no UI change if not used)
$area_id = (int)($input['area_id'] ?? 0);
$type_id = (int)($input['type_id'] ?? 0);
$dep_id  = (int)($input['dep_id'] ?? 0); // via room_areas.dep_id

if ($current_user_id <= 0 || $current_hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
}

if ($limit <= 0 || $limit > 200) $limit = 50;
if ($offset < 0) $offset = 0;

try {
    $sql = "
        SELECT
            r.room_id,
            r.hotel_id,
            r.type_id,
            r.area_id,
            r.room_no,
            r.is_active,
            r.created_at,

            a.area_name,
            a.dep_id AS area_dep_id,

            d.dep_name,

            t.type_name,
            t.description AS type_description
        FROM rooms r
        LEFT JOIN room_areas a ON a.area_id = r.area_id
        LEFT JOIN departments d ON d.dep_id = a.dep_id
        LEFT JOIN room_types t ON t.type_id = r.type_id
        WHERE r.hotel_id = :hotel_id AND r.is_active = 1
    ";

    if ($area_id > 0) $sql .= " AND r.area_id = :area_id ";
    if ($type_id > 0) $sql .= " AND r.type_id = :type_id ";
    if ($dep_id > 0)  $sql .= " AND a.dep_id = :dep_id ";

    $sql .= "
        ORDER BY r.room_no ASC, r.room_id ASC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':hotel_id', $current_hotel_id, PDO::PARAM_INT);
    if ($area_id > 0) $stmt->bindValue(':area_id', $area_id, PDO::PARAM_INT);
    if ($type_id > 0) $stmt->bindValue(':type_id', $type_id, PDO::PARAM_INT);
    if ($dep_id > 0)  $stmt->bindValue(':dep_id', $dep_id, PDO::PARAM_INT);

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
    ], 'Rooms retrieved successfully');
} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}