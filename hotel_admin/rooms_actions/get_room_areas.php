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

$current_user_id = (int)($auth_user['user_id'] ?? 0);
$current_hotel_id = (int)($auth_user['hotel_id'] ?? 0);

$dep_id = (int)($input['dep_id'] ?? 0);

$limit = (int)($input['limit'] ?? 50);
$offset = (int)($input['offset'] ?? 0);

if ($current_user_id <= 0 || $current_hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
}

if ($limit <= 0 || $limit > 200) $limit = 50;
if ($offset < 0) $offset = 0;

try {
    $sql = "
        SELECT
            ra.area_id,
            ra.area_name,
            ra.hotel_id,
            ra.dep_id,
            d.dep_name,
            ra.is_active,
            ra.sort_order
        FROM room_areas ra
        LEFT JOIN departments d ON d.dep_id = ra.dep_id
        WHERE ra.hotel_id = :hotel_id AND ra.is_active = 1
    ";

    if ($dep_id > 0) {
        $sql .= " AND ra.dep_id = :dep_id ";
    }

    $sql .= "
        ORDER BY COALESCE(ra.sort_order, 999999) ASC, ra.area_name ASC, ra.area_id ASC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':hotel_id', $current_hotel_id, PDO::PARAM_INT);
    if ($dep_id > 0) $stmt->bindValue(':dep_id', $dep_id, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit + 1, PDO::PARAM_INT); // +1 to detect has_more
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
    ], 'Room areas retrieved successfully');
} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}