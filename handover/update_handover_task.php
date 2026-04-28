<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/notifications.php';

function strv($v): string
{
    return trim((string)($v ?? ''));
}

function normalize_dt_string(string $s): string
{
    $s = trim(preg_replace('/\s+/', ' ', $s));
    return $s;
}

function dt_to_ts(?string $s): ?int
{
    $s = normalize_dt_string((string)$s);
    if ($s === '') {
        return null;
    }

    $ts = strtotime($s);
    return ($ts === false) ? null : $ts;
}

function clip(string $s, int $max = 120): string
{
    $s = trim(preg_replace('/\s+/', ' ', $s));
    if (mb_strlen($s) <= $max) {
        return $s;
    }

    return mb_substr($s, 0, $max - 1) . '…';
}

try {
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $role     = strv($auth_user['role'] ?? '');
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($user_id <= 0 || $hotel_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $input = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $task_id   = (int)($input['task_id'] ?? 0);
    $room_no   = strv($input['room_no'] ?? '');
    $title     = strv($input['title'] ?? '');
    $task_text = strv($input['task_text'] ?? '');
    $notify_at = strv($input['notify_at'] ?? '');

    if ($task_id <= 0) {
        json_fail('Missing task_id', 400);
    }

    $db = $pdo;

    $stmt = $db->prepare("
        SELECT task_id, hotel_id, dep_id, room_id, title, task_text, notify_at, created_by, status
        FROM handover_tasks
        WHERE task_id = :task_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':task_id'  => $task_id,
        ':hotel_id' => $hotel_id,
    ]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$current) {
        json_fail('Task not found', 404);
    }

    $status = strtoupper(strv($current['status'] ?? ''));
    if ($status !== 'OPEN') {
        json_fail('Task is not editable', 400);
    }

    $created_by = (int)($current['created_by'] ?? 0);
    if (!($user_id === $created_by || strtoupper($role) === 'MANAGER')) {
        json_fail('Permission denied', 403);
    }

    $task_dep_id = (int)($current['dep_id'] ?? 0);
    $new_room_id = (int)($current['room_id'] ?? 0);
    $old_room_no = '';

    if ((int)($current['room_id'] ?? 0) > 0) {
        $rs = $db->prepare("
            SELECT room_no
            FROM rooms
            WHERE room_id = :room_id
              AND hotel_id = :hotel_id
            LIMIT 1
        ");
        $rs->execute([
            ':room_id'  => (int)$current['room_id'],
            ':hotel_id' => $hotel_id,
        ]);
        $old_room_no = strv($rs->fetchColumn());
    }

    if ($room_no !== '') {
        $rs = $db->prepare("
            SELECT room_id
            FROM rooms
            WHERE room_no = :room_no
              AND hotel_id = :hotel_id
            LIMIT 1
        ");
        $rs->execute([
            ':room_no'  => $room_no,
            ':hotel_id' => $hotel_id,
        ]);
        $rid = (int)($rs->fetchColumn() ?: 0);
        if ($rid <= 0) {
            json_fail('Invalid room_no', 400);
        }
        $new_room_id = $rid;
    }

    $updates = [];
    $params  = [
        ':task_id'  => $task_id,
        ':hotel_id' => $hotel_id,
    ];

    $changed = [
        'room'   => null,
        'title'  => null,
        'text'   => null,
        'notify' => null,
    ];

    if ($room_no !== '' && $new_room_id !== (int)($current['room_id'] ?? 0)) {
        $updates[] = 'room_id = :room_id';
        $params[':room_id'] = $new_room_id;
        $changed['room'] = [$old_room_no, $room_no];
    }

    if ($title !== '' && $title !== strv($current['title'] ?? '')) {
        $updates[] = 'title = :title';
        $params[':title'] = $title;
        $changed['title'] = [strv($current['title'] ?? ''), $title];
    }

    if ($task_text !== '' && $task_text !== strv($current['task_text'] ?? '')) {
        $updates[] = 'task_text = :task_text';
        $params[':task_text'] = $task_text;
        $changed['text'] = [strv($current['task_text'] ?? ''), $task_text];
    }

    $current_notify_raw = strv($current['notify_at'] ?? '');
    $current_notify_ts  = dt_to_ts($current_notify_raw);

    if (array_key_exists('notify_at', $input)) {
        if ($notify_at === '') {
            json_fail('notify_at is required', 400);
        }

        $new_notify_ts = dt_to_ts($notify_at);
        if ($new_notify_ts === null) {
            json_fail('Invalid notify_at format', 400);
        }

        if ($current_notify_ts !== $new_notify_ts) {
            $updates[] = 'notify_at = :notify_at';
            $params[':notify_at'] = normalize_dt_string($notify_at);
            $changed['notify'] = [$current_notify_raw, normalize_dt_string($notify_at)];
        }
    } else {
        if ($current_notify_raw === '' || $current_notify_ts === null) {
            json_fail('notify_at is required', 400);
        }
    }

    if (empty($updates)) {
        json_ok([
            'updated' => false,
            'message' => 'No changes',
        ]);
    }

    $db->beginTransaction();

    $sql = "
        UPDATE handover_tasks
        SET " . implode(', ', $updates) . "
        WHERE task_id = :task_id
          AND hotel_id = :hotel_id
    ";
    $u = $db->prepare($sql);
    $u->execute($params);

    $us = $db->prepare("
        SELECT full_name
        FROM users
        WHERE user_id = :uid
          AND hotel_id = :hid
        LIMIT 1
    ");
    $us->execute([
        ':uid' => $user_id,
        ':hid' => $hotel_id,
    ]);
    $updater_name = strv($us->fetchColumn());
    if ($updater_name === '') {
        $updater_name = 'User #' . $user_id;
    }

    $parts = [];

    if ($changed['room']) {
        [$old, $new] = $changed['room'];
        $parts[] = "Room: {$old} -> {$new}";
    }

    if ($changed['title']) {
        [$old, $new] = $changed['title'];
        $parts[] = 'Title: "' . clip($old) . '" -> "' . clip($new) . '"';
    }

    if ($changed['text']) {
        [$old, $new] = $changed['text'];
        $parts[] = 'Task: "' . clip($old) . '" -> "' . clip($new) . '"';
    }

    if ($changed['notify']) {
        [$old, $new] = $changed['notify'];
        $parts[] = "Notify at: {$old} -> {$new}";
    }

    $comment_text = 'Task updated by ' . $updater_name . ': ' . implode(' | ', $parts);

    $c = $db->prepare("
        INSERT INTO comments
        (
            hotel_id,
            entity_type,
            entity_id,
            user_id,
            parent_id,
            preset_key,
            comment_text,
            source_type,
            created_at,
            is_deleted
        )
        VALUES
        (
            :hotel_id,
            'HANDOVER',
            :entity_id,
            :user_id,
            NULL,
            'UPDATED',
            :comment_text,
            'MNAR_SYSTEM',
            NOW(),
            0
        )
    ");
    $c->execute([
        ':hotel_id'     => $hotel_id,
        ':entity_id'    => $task_id,
        ':user_id'      => $user_id,
        ':comment_text' => $comment_text,
    ]);

    try {
        $stUsers = $db->prepare("
            SELECT DISTINCT ud.user_id
            FROM users_departments ud
            INNER JOIN users u
                ON u.user_id = ud.user_id
               AND u.hotel_id = ud.hotel_id
            WHERE ud.hotel_id = :hotel_id
              AND ud.dep_id = :dep_id
              AND u.is_active = 1
        ");
        $stUsers->execute([
            ':hotel_id' => $hotel_id,
            ':dep_id'   => $task_dep_id,
        ]);

        $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {
            $body = 'Task updated by ' . $updater_name . ' | ' . implode(' | ', $parts);

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'HANDOVER',
                'entity_id'     => $task_id,
                'title'         => 'Handover Task Updated',
                'body'          => $body,
                'notif_type'    => 'UPDATED',
                'event_key'     => "HANDOVER:{$task_id}:UPDATED",
            ];

            notif_broadcast($db, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // Never fail update because notification broadcast failed.
    }

    $db->commit();

    json_ok([
        'updated'      => true,
        'task_id'      => $task_id,
        'comment_text' => $comment_text,
    ]);

} catch (Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    json_fail($e->getMessage(), 200);
}