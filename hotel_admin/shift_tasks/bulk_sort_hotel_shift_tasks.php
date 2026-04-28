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

$items = $input['items'] ?? null;
if (!is_array($items) || count($items) === 0) {
    json_fail('items is required');
}

try {
    $pdo->beginTransaction();

    $updated = 0;
    $skipped = 0;

    // pre-check ownership in one query
    $ids = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $id = (int)($it['hotel_task_id'] ?? 0);
        if ($id > 0) $ids[] = $id;
    }
    $ids = array_values(array_unique($ids));

    if (count($ids) === 0) {
        $pdo->rollBack();
        json_fail('Invalid items');
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $own = $pdo->prepare("
        SELECT hotel_task_id
        FROM hotel_shift_tasks
        WHERE hotel_id = ?
          AND hotel_task_id IN ($placeholders)
    ");
    $own->execute(array_merge([$current_hotel_id], $ids));

    $owned = [];
    while ($r = $own->fetch(PDO::FETCH_ASSOC)) {
        $owned[(int)$r['hotel_task_id']] = true;
    }

    $upd = $pdo->prepare("
        UPDATE hotel_shift_tasks
        SET sort_order = :sort_order,
            updated_at = NOW(),
            updated_by = :updated_by
        WHERE hotel_task_id = :id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");

    foreach ($items as $it) {
        if (!is_array($it)) { $skipped++; continue; }

        $id = (int)($it['hotel_task_id'] ?? 0);
        $sort_order = (int)($it['sort_order'] ?? 0);

        if ($id <= 0 || !isset($owned[$id])) {
            $skipped++;
            continue;
        }

        $upd->execute([
            ':sort_order' => $sort_order,
            ':updated_by' => $current_user_id,
            ':id' => $id,
            ':hotel_id' => $current_hotel_id,
        ]);

        $updated++;
    }

    $pdo->commit();

    json_ok([
        'updated' => $updated,
        'skipped' => $skipped,
    ], 'Sort order saved successfully');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    json_fail('Server error');
}