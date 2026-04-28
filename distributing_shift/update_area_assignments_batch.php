<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function notify_distributing_shift_assignment(
    PDO $pdo,
    int $hotel_id,
    int $area_id,
    int $assigned_to,
    int $actor_user_id,
    string $batch_key
): void {
    $sql = "
        INSERT IGNORE INTO notifications
        (
            hotel_id,
            user_id,
            actor_user_id,
            entity_type,
            entity_id,
            title,
            body,
            is_read,
            created_at,
            updated_at,
            event_key,
            notif_type
        )
        SELECT
            ra.hotel_id AS hotel_id,
            :assigned_to AS user_id,
            :actor_user_id AS actor_user_id,
            'DISTRIBUTING_SHIFT' AS entity_type,
            ra.area_id AS entity_id,
            CONCAT('New Area Assignment - ', ra.area_name) AS title,
            CONCAT('You have been assigned to area: ', ra.area_name) AS body,
            0 AS is_read,
            NOW() AS created_at,
            NOW() AS updated_at,
            CONCAT('DS:', ra.area_id, ':ASSIGNMENT_ADDED:', :assigned_to, ':', :batch_key) AS event_key,
            'ASSIGNMENT_ADDED' AS notif_type
        FROM room_areas ra
        WHERE ra.hotel_id = :hotel_id
          AND ra.area_id = :area_id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':hotel_id'      => $hotel_id,
        ':area_id'       => $area_id,
        ':assigned_to'   => $assigned_to,
        ':actor_user_id' => $actor_user_id,
        ':batch_key'     => $batch_key,
    ]);
}

function log_distributing_shift_assignment_comment(
    PDO $pdo,
    int $hotel_id,
    int $area_id,
    int $actor_user_id,
    int $assigned_to,
    string $assignment_type
): void {
    $sql = "
        INSERT INTO comments
        (
            entity_type,
            entity_id,
            source_type,
            hotel_id,
            user_id,
            parent_id,
            preset_key,
            comment_text,
            is_deleted,
            created_at
        )
        SELECT
            'DISTRIBUTING_SHIFT' AS entity_type,
            ra.area_id AS entity_id,
            'MNAR_SYSTEM' AS source_type,
            ra.hotel_id AS hotel_id,
            :actor_user_id AS user_id,
            NULL AS parent_id,
            'ASSIGNMENT_ADDED' AS preset_key,
            CONCAT(
                'Assignment added: ',
                u.full_name,
                ' (',
                :assignment_type,
                ') to area ',
                ra.area_name
            ) AS comment_text,
            0 AS is_deleted,
            NOW() AS created_at
        FROM room_areas ra
        INNER JOIN users u
            ON u.user_id = :assigned_to
           AND u.hotel_id = ra.hotel_id
        WHERE ra.hotel_id = :hotel_id
          AND ra.area_id = :area_id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':hotel_id'        => $hotel_id,
        ':area_id'         => $area_id,
        ':actor_user_id'   => $actor_user_id,
        ':assigned_to'     => $assigned_to,
        ':assignment_type' => strtoupper(trim($assignment_type)),
    ]);
}

try {
    $auth_user_id  = (int)($auth_user['user_id'] ?? 0);
    $auth_hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($auth_user_id <= 0 || $auth_hotel_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $input   = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $dep_id  = (int)($input['dep_id'] ?? 0);
    $updates = $input['updates'] ?? null;

    if ($dep_id <= 0 || !is_array($updates)) {
        json_fail('Invalid data', 400);
    }

    $batch_key = date('YmdHis') . ':' . $auth_user_id;

    $pdo->beginTransaction();

    foreach ($updates as $item) {
        $area_id  = (int)($item['area_id'] ?? 0);
        $user_ids = $item['user_ids'] ?? [];

        if ($area_id <= 0 || !is_array($user_ids)) {
            throw new Exception('Invalid update item');
        }

        $clean_ids = [];
        foreach ($user_ids as $uid) {
            $uid = (int)$uid;
            if ($uid > 0) {
                $clean_ids[$uid] = true;
            }
        }
        $user_ids = array_keys($clean_ids);

        $stmt = $pdo->prepare("
            SELECT 1
            FROM room_areas
            WHERE hotel_id = ?
              AND area_id = ?
              AND dep_id = ?
              AND is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$auth_hotel_id, $area_id, $dep_id]);
        if (!$stmt->fetch()) {
            throw new Exception('Invalid area for this department');
        }

        $stmt = $pdo->prepare("
            UPDATE assignments
            SET completed_at = NOW()
            WHERE hotel_id = ?
              AND entity_type = 'DISTRIBUTING_SHIFT'
              AND entity_id = ?
              AND completed_at IS NULL
        ");
        $stmt->execute([$auth_hotel_id, $area_id]);

        if (empty($user_ids)) {
            continue;
        }

        $wanted = [];
        foreach ($user_ids as $i => $uid) {
            $wanted[(int)$uid] = ($i === 0) ? 'primary' : 'collaborator';
        }

        foreach ($wanted as $uid => $atype) {
            $stmt = $pdo->prepare("
                UPDATE assignments
                SET completed_at = NULL,
                    assigned_by = ?,
                    assigned_at = NOW(),
                    assignment_type = ?
                WHERE hotel_id = ?
                  AND entity_type = 'DISTRIBUTING_SHIFT'
                  AND entity_id = ?
                  AND assigned_to = ?
                LIMIT 1
            ");
            $stmt->execute([$auth_user_id, $atype, $auth_hotel_id, $area_id, $uid]);

            if ($stmt->rowCount() === 0) {
                $stmt = $pdo->prepare("
                    INSERT INTO assignments
                        (
                            assigned_at,
                            assigned_by,
                            entity_type,
                            entity_id,
                            assigned_to,
                            assignment_type,
                            completed_at,
                            hotel_id
                        )
                    VALUES
                        (NOW(), ?, 'DISTRIBUTING_SHIFT', ?, ?, ?, NULL, ?)
                ");
                $stmt->execute([$auth_user_id, $area_id, $uid, $atype, $auth_hotel_id]);
            }

            log_distributing_shift_assignment_comment(
                $pdo,
                $auth_hotel_id,
                $area_id,
                $auth_user_id,
                (int)$uid,
                (string)$atype
            );

            notify_distributing_shift_assignment(
                $pdo,
                $auth_hotel_id,
                $area_id,
                (int)$uid,
                $auth_user_id,
                $batch_key
            );
        }
    }

    $pdo->commit();

    json_ok([
        'saved' => true,
    ], 'OK');

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    json_fail('Server error', [
        'error' => $e->getMessage(),
    ]);
}