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

$hotel_task_id = (int)($input['hotel_task_id'] ?? 0);
if ($hotel_task_id <= 0) {
    json_fail('hotel_task_id is required');
}

try {
    // ensure it belongs to this hotel
    $chk = $pdo->prepare("
        SELECT hotel_task_id, is_active
        FROM hotel_shift_tasks
        WHERE hotel_task_id = :id AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $chk->execute([
        ':id' => $hotel_task_id,
        ':hotel_id' => $current_hotel_id,
    ]);

    $row = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        http_response_code(404);
        json_fail('Task not found');
    }

    // already inactive -> ok
    if ((int)$row['is_active'] === 0) {
        json_ok(['hotel_task_id' => $hotel_task_id], 'Task already inactive');
    }

    $upd = $pdo->prepare("
        UPDATE hotel_shift_tasks
        SET is_active = 0,
            updated_at = NOW(),
            updated_by = :updated_by
        WHERE hotel_task_id = :id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $upd->execute([
        ':updated_by' => $current_user_id,
        ':id' => $hotel_task_id,
        ':hotel_id' => $current_hotel_id,
    ]);

    json_ok(['hotel_task_id' => $hotel_task_id], 'Task deactivated successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}