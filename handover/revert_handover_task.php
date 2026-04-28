<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/notifications.php';

function _s($v): string
{
    return trim((string)($v ?? ''));
}

try {
    if (!isset($auth_user) || !is_array($auth_user)) {
        $auth_user = [];
    }

    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($user_id <= 0 || $hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized', 401);
    }

    $raw = (string)file_get_contents('php://input');
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        $body = [];
    }

    $task_id = (int)($body['task_id'] ?? 0);
    $dep_id  = (int)($body['dep_id'] ?? 0);

    if ($task_id <= 0) {
        http_response_code(400);
        json_fail('Missing task_id', 400);
    }

    $stmt = $pdo->prepare("
        SELECT task_id, hotel_id, dep_id, status, title
        FROM handover_tasks
        WHERE task_id = :tid
          AND hotel_id = :hid
        LIMIT 1
    ");
    $stmt->execute([
        ':tid' => $task_id,
        ':hid' => $hotel_id,
    ]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$task) {
        http_response_code(404);
        json_fail('Task not found', 404);
    }

    if ($dep_id > 0 && (int)$task['dep_id'] !== $dep_id) {
        http_response_code(403);
        json_fail('Invalid department', 403);
    }

    if (strtoupper(_s($task['status'])) !== 'DONE') {
        http_response_code(400);
        json_fail('Task is not DONE', 400);
    }

    $task_dep_id = (int)($task['dep_id'] ?? 0);
    $task_title  = _s($task['title'] ?? '');

    $stmt = $pdo->prepare("
        SELECT u.full_name, p.position_name
        FROM users u
        LEFT JOIN users_departments ud
          ON ud.user_id = u.user_id
         AND ud.hotel_id = :h
         AND ud.is_primary = 1
        LEFT JOIN positions p
          ON p.position_id = ud.position_id
        WHERE u.user_id = :u
          AND u.hotel_id = :h
        LIMIT 1
    ");
    $stmt->execute([
        ':u' => $user_id,
        ':h' => $hotel_id,
    ]);
    $me = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $byLabel = trim(
        (_s($me['full_name'] ?? '')) .
        (empty($me['position_name']) ? '' : ' · ' . _s($me['position_name']))
    );
    if ($byLabel === '') {
        $byLabel = 'User #' . $user_id;
    }

    $commentText = "Task reverted to OPEN by {$byLabel}";

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        UPDATE handover_tasks
        SET status = 'OPEN',
            done_by = NULL,
            done_at = NULL
        WHERE task_id = :tid
          AND hotel_id = :hid
    ");
    $stmt->execute([
        ':tid' => $task_id,
        ':hid' => $hotel_id,
    ]);

    $stmt = $pdo->prepare("
        INSERT INTO comments
        (
            hotel_id,
            entity_type,
            entity_id,
            user_id,
            preset_key,
            comment_text,
            parent_id,
            source_type,
            created_at,
            is_deleted
        )
        VALUES
        (
            :h,
            'HANDOVER',
            :eid,
            :uid,
            'REOPENED',
            :txt,
            NULL,
            'MNAR_SYSTEM',
            NOW(),
            0
        )
    ");
    $stmt->execute([
        ':h'   => $hotel_id,
        ':eid' => $task_id,
        ':uid' => $user_id,
        ':txt' => $commentText,
    ]);

    try {
        $stUsers = $pdo->prepare("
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
            $bodyText = 'Task "' . $task_title . '" was reopened by ' . $byLabel . '.';

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'HANDOVER',
                'entity_id'     => $task_id,
                'title'         => 'Handover Task Reopened',
                'body'          => $bodyText,
                'notif_type'    => 'REOPENED',
                'event_key'     => "HANDOVER:{$task_id}:REOPENED",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // Never fail reopen because notification broadcast failed.
    }

    $pdo->commit();

    json_ok([
        'task_id'      => $task_id,
        'status'       => 'OPEN',
        'comment_text' => $commentText,
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    json_fail($e->getMessage(), 200);
}