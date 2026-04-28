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

$task_ids = $input['task_ids'] ?? null; // array of global task_id
$tasks    = $input['tasks'] ?? null;    // array of manual tasks

if (!is_array($task_ids) && !is_array($tasks)) {
    json_fail('task_ids or tasks is required');
}

function _valid_shift(string $shift): bool {
    return in_array($shift, ['AM','PM','NIGHT','GENERAL'], true);
}

try {
    $pdo->beginTransaction();

    $inserted = 0;
    $skipped  = 0;

    // ----------------------------
    // 1) Import from global_shift_tasks by IDs
    // ----------------------------
    if (is_array($task_ids) && count($task_ids) > 0) {
        // sanitize ids
        $ids = [];
        foreach ($task_ids as $id) {
            $id = (int)$id;
            if ($id > 0) $ids[] = $id;
        }
        $ids = array_values(array_unique($ids));
        if (count($ids) === 0) {
            $pdo->rollBack();
            json_fail('Invalid task_ids');
        }

        // fetch globals
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sel = $pdo->prepare("
            SELECT task_id, dep_id, position_id, shift, task_title, task_details
            FROM global_shift_tasks
            WHERE task_id IN ($placeholders) AND is_active = 1
        ");
        $sel->execute($ids);
        $globals = $sel->fetchAll(PDO::FETCH_ASSOC);

        foreach ($globals as $g) {
            $dep_id      = (int)$g['dep_id'];
            $position_id = (int)$g['position_id'];
            $shift       = (string)$g['shift'];
            $title       = trim((string)$g['task_title']);
            $details     = $g['task_details'];

            if ($dep_id <= 0 || $position_id <= 0 || $title === '' || !_valid_shift($shift)) {
                $skipped++;
                continue;
            }

            // prevent duplicates in hotel table
            $chk = $pdo->prepare("
                SELECT hotel_task_id
                FROM hotel_shift_tasks
                WHERE hotel_id = :hotel_id
                  AND dep_id = :dep_id
                  AND position_id = :position_id
                  AND shift = :shift
                  AND task_title = :title
                LIMIT 1
            ");
            $chk->execute([
                ':hotel_id' => $current_hotel_id,
                ':dep_id' => $dep_id,
                ':position_id' => $position_id,
                ':shift' => $shift,
                ':title' => $title,
            ]);

            if ($chk->fetch(PDO::FETCH_ASSOC)) {
                $skipped++;
                continue;
            }

            $ins = $pdo->prepare("
                INSERT INTO hotel_shift_tasks
                    (hotel_id, dep_id, position_id, shift, task_title, task_details, is_active, sort_order, created_by, created_at)
                VALUES
                    (:hotel_id, :dep_id, :position_id, :shift, :title, :details, 1, 0, :created_by, NOW())
            ");
            $ins->execute([
                ':hotel_id' => $current_hotel_id,
                ':dep_id' => $dep_id,
                ':position_id' => $position_id,
                ':shift' => $shift,
                ':title' => $title,
                ':details' => $details,
                ':created_by' => $current_user_id,
            ]);

            $inserted++;
        }
    }

    // ----------------------------
    // 2) Manual add (customized by hotel admin)
    // ----------------------------
    if (is_array($tasks) && count($tasks) > 0) {
        foreach ($tasks as $t) {
            if (!is_array($t)) { $skipped++; continue; }

            $dep_id      = (int)($t['dep_id'] ?? 0);
            $position_id = (int)($t['position_id'] ?? 0);
            $shift       = trim((string)($t['shift'] ?? ''));
            $title       = trim((string)($t['task_title'] ?? ''));
            $details     = $t['task_details'] ?? null;
            $sort_order  = (int)($t['sort_order'] ?? 0);
            $is_active   = (int)($t['is_active'] ?? 1);

            if ($dep_id <= 0 || $position_id <= 0 || $title === '' || !_valid_shift($shift)) {
                $skipped++;
                continue;
            }

            if ($is_active !== 0 && $is_active !== 1) $is_active = 1;

            // prevent duplicates in hotel table
            $chk = $pdo->prepare("
                SELECT hotel_task_id
                FROM hotel_shift_tasks
                WHERE hotel_id = :hotel_id
                  AND dep_id = :dep_id
                  AND position_id = :position_id
                  AND shift = :shift
                  AND task_title = :title
                LIMIT 1
            ");
            $chk->execute([
                ':hotel_id' => $current_hotel_id,
                ':dep_id' => $dep_id,
                ':position_id' => $position_id,
                ':shift' => $shift,
                ':title' => $title,
            ]);

            if ($chk->fetch(PDO::FETCH_ASSOC)) {
                $skipped++;
                continue;
            }

            $ins = $pdo->prepare("
                INSERT INTO hotel_shift_tasks
                    (hotel_id, dep_id, position_id, shift, task_title, task_details, is_active, sort_order, created_by, created_at)
                VALUES
                    (:hotel_id, :dep_id, :position_id, :shift, :title, :details, :is_active, :sort_order, :created_by, NOW())
            ");
            $ins->execute([
                ':hotel_id' => $current_hotel_id,
                ':dep_id' => $dep_id,
                ':position_id' => $position_id,
                ':shift' => $shift,
                ':title' => $title,
                ':details' => $details,
                ':is_active' => $is_active,
                ':sort_order' => $sort_order,
                ':created_by' => $current_user_id,
            ]);

            $inserted++;
        }
    }

    $pdo->commit();

    json_ok([
        'inserted' => $inserted,
        'skipped' => $skipped,
    ], 'Hotel tasks saved successfully');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    json_fail('Server error');
}