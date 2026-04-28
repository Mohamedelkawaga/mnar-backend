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

function _valid_shift(string $shift): bool {
    return in_array($shift, ['AM','PM','NIGHT','GENERAL'], true);
}

try {
    // ensure task belongs to this hotel
    $chk = $pdo->prepare("
        SELECT hotel_task_id
        FROM hotel_shift_tasks
        WHERE hotel_task_id = :id AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $chk->execute([
        ':id' => $hotel_task_id,
        ':hotel_id' => $current_hotel_id,
    ]);
    if (!$chk->fetch(PDO::FETCH_ASSOC)) {
        http_response_code(404);
        json_fail('Task not found');
    }

    $fields = [];
    $params = [
        ':id' => $hotel_task_id,
        ':hotel_id' => $current_hotel_id,
        ':updated_by' => $current_user_id,
    ];

    if (array_key_exists('task_title', $input)) {
        $title = trim((string)$input['task_title']);
        if ($title === '') json_fail('task_title cannot be empty');
        $fields[] = "task_title = :task_title";
        $params[':task_title'] = $title;
    }

    if (array_key_exists('task_details', $input)) {
        $fields[] = "task_details = :task_details";
        $params[':task_details'] = $input['task_details'];
    }

    if (array_key_exists('dep_id', $input)) {
        $dep_id = (int)$input['dep_id'];
        if ($dep_id <= 0) json_fail('Invalid dep_id');
        $fields[] = "dep_id = :dep_id";
        $params[':dep_id'] = $dep_id;
    }

    if (array_key_exists('position_id', $input)) {
        $position_id = (int)$input['position_id'];
        if ($position_id <= 0) json_fail('Invalid position_id');
        $fields[] = "position_id = :position_id";
        $params[':position_id'] = $position_id;
    }

    if (array_key_exists('shift', $input)) {
        $shift = trim((string)$input['shift']);
        if (!_valid_shift($shift)) json_fail('Invalid shift');
        $fields[] = "shift = :shift";
        $params[':shift'] = $shift;
    }

    if (array_key_exists('is_active', $input)) {
        $is_active = ((int)$input['is_active']) === 1 ? 1 : 0;
        $fields[] = "is_active = :is_active";
        $params[':is_active'] = $is_active;
    }

    if (array_key_exists('sort_order', $input)) {
        $sort_order = (int)$input['sort_order'];
        $fields[] = "sort_order = :sort_order";
        $params[':sort_order'] = $sort_order;
    }

    if (count($fields) === 0) {
        json_fail('No fields to update');
    }

    $sql = "
        UPDATE hotel_shift_tasks
        SET " . implode(",\n            ", $fields) . ",
            updated_at = NOW(),
            updated_by = :updated_by
        WHERE hotel_task_id = :id
          AND hotel_id = :hotel_id
        LIMIT 1
    ";

    $upd = $pdo->prepare($sql);
    $upd->execute($params);

    json_ok([
        'hotel_task_id' => $hotel_task_id,
    ], 'Hotel task updated successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}