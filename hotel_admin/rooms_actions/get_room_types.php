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

$limit = (int)($input['limit'] ?? 50);
$offset = (int)($input['offset'] ?? 0);

if ($current_user_id <= 0 || $current_hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
}

if ($limit <= 0 || $limit > 200) $limit = 50;
if ($offset < 0) $offset = 0;

try {
    $stmt = $pdo->prepare("
        SELECT
            type_id,
            hotel_id,
            type_name,
            description,
            sort_order,
            is_active,
            created_at
        FROM room_types
        WHERE hotel_id = :hotel_id AND is_active = 1
        ORDER BY COALESCE(sort_order, 999999) ASC, type_name ASC, type_id ASC
        LIMIT :lim OFFSET :off
    ");
    $stmt->bindValue(':hotel_id', $current_hotel_id, PDO::PARAM_INT);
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
    ], 'Room types retrieved successfully');
} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}