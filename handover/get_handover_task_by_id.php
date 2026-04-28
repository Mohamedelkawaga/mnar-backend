<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string
{
    return trim((string)($v ?? ''));
}

function read_json_body(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        $cached = [];
        return $cached;
    }

    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

function input_param(string $key)
{
    if (isset($_GET[$key])) {
        return $_GET[$key];
    }
    if (isset($_POST[$key])) {
        return $_POST[$key];
    }

    $json = read_json_body();
    return $json[$key] ?? null;
}

try {
    $input = read_json_body();

    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    if ($hotel_id <= 0) {
        $hotel_id = (int)($input['hotel_id'] ?? 0);
    }

    $user_id = (int)($auth_user['user_id'] ?? 0);

    $task_raw = input_param('task_id');
    $task_str = strv($task_raw);
    if ($task_str === '' || !ctype_digit($task_str)) {
        json_fail('task_id is required', 400);
    }
    $task_id = (int)$task_str;

    if ($hotel_id <= 0 || $task_id <= 0 || $user_id <= 0) {
        json_fail('Invalid data', 400);
    }

    $sqlTask = "
        SELECT
            t.task_id,
            t.hotel_id,
            t.dep_id,
            t.reported_by,
            t.created_by,
            ucreator.full_name AS created_by_name,
            t.title,
            t.room_id,
            r.room_no,
            rt.type_name,
            t.task_text,
            t.notify_at,
            t.created_at,
            t.status,
            t.done_by,
            udone.full_name AS done_by_name,
            t.done_at
        FROM handover_tasks t
        LEFT JOIN users ucreator
            ON ucreator.user_id = t.created_by
           AND ucreator.hotel_id = t.hotel_id
        LEFT JOIN users udone
            ON udone.user_id = t.done_by
           AND udone.hotel_id = t.hotel_id
        LEFT JOIN rooms r
            ON r.room_id = t.room_id
        LEFT JOIN room_types rt
            ON rt.type_id = r.type_id
        WHERE t.hotel_id = :hotel_id
          AND t.task_id = :task_id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sqlTask);
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':task_id'  => $task_id,
    ]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$task) {
        json_fail('Not found', 404);
    }

    $sqlAssign = "
        SELECT
            a.entity_id AS task_id,
            a.id AS assignment_id,
            a.assigned_at,
            a.assignment_type,
            a.assigned_to,
            uto.full_name AS assigned_to_name,
            pto.position_name AS assigned_to_position,
            a.assigned_by,
            uby.full_name AS assigned_by_name,
            pby.position_name AS assigned_by_position
        FROM assignments a
        LEFT JOIN users uto
            ON uto.user_id = a.assigned_to
           AND uto.hotel_id = a.hotel_id
        LEFT JOIN users uby
            ON uby.user_id = a.assigned_by
           AND uby.hotel_id = a.hotel_id

        LEFT JOIN users_departments ud_to
               ON ud_to.user_id = a.assigned_to
              AND ud_to.hotel_id = ?
              AND ud_to.is_primary = 1
        LEFT JOIN positions pto
               ON pto.position_id = ud_to.position_id

        LEFT JOIN users_departments ud_by
               ON ud_by.user_id = a.assigned_by
              AND ud_by.hotel_id = ?
              AND ud_by.is_primary = 1
        LEFT JOIN positions pby
               ON pby.position_id = ud_by.position_id

        WHERE a.entity_type = 'HANDOVER'
          AND a.hotel_id = ?
          AND a.entity_id = ?
        ORDER BY a.assigned_at DESC, a.id DESC
    ";

    $stmtA = $pdo->prepare($sqlAssign);
    $stmtA->execute([$hotel_id, $hotel_id, $hotel_id, $task_id]);
    $rows = $stmtA->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $list = [];
    foreach ($rows as $a) {
        $list[] = [
            'assignment_id' => isset($a['assignment_id']) ? (int)$a['assignment_id'] : null,
            'assigned_at' => $a['assigned_at'] ?? null,
            'assignment_type' => $a['assignment_type'] ?? null,
            'assigned_to' => isset($a['assigned_to']) ? (int)$a['assigned_to'] : null,
            'assigned_to_name' => $a['assigned_to_name'] ?? null,
            'assigned_to_position' => $a['assigned_to_position'] ?? null,
            'assigned_by' => isset($a['assigned_by']) ? (int)$a['assigned_by'] : null,
            'assigned_by_name' => $a['assigned_by_name'] ?? null,
            'assigned_by_position' => $a['assigned_by_position'] ?? null,
        ];
    }

    $task['assignments_list'] = $list;
    $task['assignments_count'] = count($list);

    if (!empty($list)) {
        $latest = $list[0];
        $task['assignment_id'] = $latest['assignment_id'];
        $task['assignment_type'] = $latest['assignment_type'];
        $task['assigned_at'] = $latest['assigned_at'];
        $task['assigned_to'] = $latest['assigned_to'];
        $task['assigned_to_name'] = $latest['assigned_to_name'];
        $task['assigned_to_position'] = $latest['assigned_to_position'];
        $task['assigned_by'] = $latest['assigned_by'];
        $task['assigned_by_name'] = $latest['assigned_by_name'];
        $task['assigned_by_position'] = $latest['assigned_by_position'];
        $task['is_assigned_to_me'] = ($user_id > 0 && (int)$latest['assigned_to'] === $user_id) ? 1 : 0;
    } else {
        $task['assignment_id'] = null;
        $task['assignment_type'] = null;
        $task['assigned_at'] = null;
        $task['assigned_to'] = null;
        $task['assigned_to_name'] = null;
        $task['assigned_to_position'] = null;
        $task['assigned_by'] = null;
        $task['assigned_by_name'] = null;
        $task['assigned_by_position'] = null;
        $task['is_assigned_to_me'] = 0;
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS ccount
        FROM comments
        WHERE hotel_id = :hotel_id
          AND entity_type = 'HANDOVER'
          AND entity_id = :task_id
          AND is_deleted = 0
    ");
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':task_id'  => $task_id,
    ]);
    $task['comments_count'] = (int)($stmt->fetchColumn() ?: 0);

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS acount
        FROM acknowledgements
        WHERE entity_type = 'HANDOVER'
          AND entity_id = :task_id
    ");
    $stmt->execute([
        ':task_id' => $task_id,
    ]);
    $task['ack_count'] = (int)($stmt->fetchColumn() ?: 0);

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS tcount
        FROM attachments
        WHERE entity_type = 'HANDOVER'
          AND entity_id = :task_id
          AND is_deleted = 0
    ");
    $stmt->execute([
        ':task_id' => $task_id,
    ]);
    $task['attachments_count'] = (int)($stmt->fetchColumn() ?: 0);

    $stmt = $pdo->prepare("
        SELECT 1
        FROM acknowledgements
        WHERE entity_type = 'HANDOVER'
          AND entity_id = :task_id
          AND user_id = :user_id
        LIMIT 1
    ");
    $stmt->execute([
        ':task_id' => $task_id,
        ':user_id' => $user_id,
    ]);
    $task['is_acked'] = $stmt->fetch(PDO::FETCH_ASSOC) ? 1 : 0;

    json_ok($task);

} catch (Throwable $e) {
    json_fail($e->getMessage());
}