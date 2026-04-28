<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/response.php';

function fetch_ack_creator_user_id(
    PDO $pdo,
    int $hotel_id,
    string $entity_type,
    int $entity_id
): int {
    switch ($entity_type) {
        case 'GUEST_REQUEST':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM guest_requests
                WHERE req_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        case 'HANDOVER':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM handover_tasks
                WHERE task_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        case 'INTERNAL_REQUEST':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM internal_requests
                WHERE ir_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        case 'MANAGER_INSTRUCTION':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM instructions_managers
                WHERE instr_m_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        case 'DEPARTMENT_INSTRUCTION':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM instructions_for_departments
                WHERE instr_d_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        case 'GUEST_SURVEY':
            $stmt = $pdo->prepare("
                SELECT GCS_ENTERED_BY
                FROM gc_surveys
                WHERE GCS_ID = :id
                  AND GCS_HOTEL_ID = :hotel_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        case 'GUEST_COMPLAINT':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM guest_complaint
                WHERE complaint_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        case 'DISTRIBUTING_SHIFT':
            $stmt = $pdo->prepare("
                SELECT assigned_by
                FROM assignments
                WHERE entity_type = 'DISTRIBUTING_SHIFT'
                  AND entity_id = :id
                  AND hotel_id = :hotel_id
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        case 'DAILY_REPORT':
            $stmt = $pdo->prepare("
                SELECT user_id
                FROM daily_reports
                WHERE dr_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id' => $entity_id,
                ':hotel_id' => $hotel_id,
            ]);
            return (int)$stmt->fetchColumn();

        default:
            return 0;
    }
}

function fetch_ack_assigned_users(
    PDO $pdo,
    int $hotel_id,
    string $entity_type,
    int $entity_id
): array {
    $stmt = $pdo->prepare("
        SELECT DISTINCT assigned_to
        FROM assignments
        WHERE hotel_id = :hotel_id
          AND entity_type = :entity_type
          AND entity_id = :entity_id
          AND assigned_to IS NOT NULL
          AND completed_at IS NULL
    ");
    $stmt->execute([
        ':hotel_id'    => $hotel_id,
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
    ]);

    $ids = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        $uid = (int)$uid;
        if ($uid > 0) {
            $ids[$uid] = true;
        }
    }

    return array_map('intval', array_keys($ids));
}

function notify_ack_agreed(
    PDO $pdo,
    int $hotel_id,
    string $entity_type,
    int $entity_id,
    int $actor_user_id,
    string $batch_key
): void {
    $recipientIds = [];

    $creatorUserId = fetch_ack_creator_user_id(
        $pdo,
        $hotel_id,
        $entity_type,
        $entity_id
    );

    if ($creatorUserId > 0 && $creatorUserId !== $actor_user_id) {
        $recipientIds[$creatorUserId] = true;
    }

    $assignedUsers = fetch_ack_assigned_users(
        $pdo,
        $hotel_id,
        $entity_type,
        $entity_id
    );

    foreach ($assignedUsers as $uid) {
        if ($uid > 0 && $uid !== $actor_user_id) {
            $recipientIds[$uid] = true;
        }
    }

    if (empty($recipientIds)) {
        return;
    }

    $actorStmt = $pdo->prepare("
        SELECT full_name
        FROM users
        WHERE user_id = :user_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $actorStmt->execute([
        ':user_id'  => $actor_user_id,
        ':hotel_id' => $hotel_id,
    ]);

    $actorName = trim((string)$actorStmt->fetchColumn());
    if ($actorName === '') {
        $actorName = 'A user';
    }

    $title = 'Acknowledgement Added';
    $body  = "{$actorName} acknowledged this item.";

    $insert = $pdo->prepare("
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
        VALUES
        (
            :hotel_id,
            :user_id,
            :actor_user_id,
            :entity_type,
            :entity_id,
            :title,
            :body,
            0,
            NOW(),
            NOW(),
            :event_key,
            'ACK_AGREED'
        )
    ");

    foreach (array_keys($recipientIds) as $recipientUserId) {
        $insert->execute([
            ':hotel_id'      => $hotel_id,
            ':user_id'       => (int)$recipientUserId,
            ':actor_user_id' => $actor_user_id,
            ':entity_type'   => $entity_type,
            ':entity_id'     => $entity_id,
            ':title'         => $title,
            ':body'          => $body,
            ':event_key'     => 'ACK_AGREED:' . $entity_type . ':' . $entity_id . ':' . $recipientUserId . ':' . $batch_key,
        ]);
    }
}

try {
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)(
        $auth_user['hotel_id']
        ?? $auth_user['hotel']['hotel_id']
        ?? 0
    );

    if ($user_id <= 0 || $hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    $data = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($data) || empty($data)) {
        $data = $_POST;
    }

    if (empty($data['entity_type']) || empty($data['entity_id'])) {
        json_fail('entity_type and entity_id are required');
    }

    $entity_type = strtoupper(trim((string)$data['entity_type']));
    $entity_id   = (int)$data['entity_id'];

    if ($entity_id <= 0) {
        json_fail('Invalid entity_id');
    }

    $allowedTypes = [
        'MANAGER_INSTRUCTION',
        'DEPARTMENT_INSTRUCTION',
        'INTERNAL_REQUEST',
        'DISTRIBUTING_SHIFT',
        'GUEST_COMPLAINT',
        'GUEST_SURVEY',
        'GUEST_REQUEST',
        'HANDOVER',
        'DAILY_REPORT',
    ];

    if (!in_array($entity_type, $allowedTypes, true)) {
        json_fail('Invalid entity_type');
    }

    $chk = null;

    switch ($entity_type) {
        case 'MANAGER_INSTRUCTION':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM instructions_managers
                WHERE instr_m_id = :id
                  AND hotel_id = :hotel_id
            ");
            break;

        case 'DEPARTMENT_INSTRUCTION':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM instructions_for_departments
                WHERE instr_d_id = :id
                  AND hotel_id = :hotel_id
            ");
            break;

        case 'DISTRIBUTING_SHIFT':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM assignments
                WHERE entity_type = 'DISTRIBUTING_SHIFT'
                  AND entity_id = :id
                  AND hotel_id = :hotel_id
            ");
            break;

        case 'INTERNAL_REQUEST':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM internal_requests
                WHERE ir_id = :id
                  AND hotel_id = :hotel_id
            ");
            break;

        case 'GUEST_COMPLAINT':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM guest_complaint
                WHERE complaint_id = :id
                  AND hotel_id = :hotel_id
            ");
            break;

        case 'GUEST_SURVEY':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM gc_surveys
                WHERE GCS_ID = :id
                  AND GCS_HOTEL_ID = :hotel_id
            ");
            break;

        case 'GUEST_REQUEST':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM guest_requests gr
                INNER JOIN rooms r
                    ON r.room_id = gr.room_id
                WHERE gr.req_id = :id
                  AND r.hotel_id = :hotel_id
                  AND (
                        EXISTS (
                            SELECT 1
                            FROM users_departments ud
                            WHERE ud.user_id = :user_id
                              AND ud.hotel_id = :hotel_id
                              AND ud.dep_id = gr.dep_id
                        )
                        OR EXISTS (
                            SELECT 1
                            FROM assignments a
                            WHERE a.entity_type = 'GUEST_REQUEST'
                              AND a.entity_id = gr.req_id
                              AND a.hotel_id = :hotel_id
                              AND a.assigned_to = :user_id
                              AND a.completed_at IS NULL
                        )
                  )
            ");
            break;

        case 'HANDOVER':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM handover_tasks
                WHERE task_id = :id
                  AND hotel_id = :hotel_id
            ");
            break;

        case 'DAILY_REPORT':
            $chk = $pdo->prepare("
                SELECT COUNT(*)
                FROM daily_reports
                WHERE dr_id = :id
                  AND hotel_id = :hotel_id
            ");
            break;

        default:
            json_fail('Entity verification is not configured for this entity_type');
    }

    $chkParams = [
        ':id'       => $entity_id,
        ':hotel_id' => $hotel_id,
    ];

    if ($entity_type === 'GUEST_REQUEST') {
        $chkParams[':user_id'] = $user_id;
    }

    $chk->execute($chkParams);

    if ((int)$chk->fetchColumn() === 0) {
        json_fail('Entity not found or not allowed');
    }

    $exists = $pdo->prepare("
        SELECT COUNT(*)
        FROM acknowledgements
        WHERE entity_type = :entity_type
          AND entity_id = :entity_id
          AND user_id = :user_id
    ");
    $exists->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
        ':user_id'     => $user_id,
    ]);

    if ((int)$exists->fetchColumn() > 0) {
        json_ok([], 'Already acknowledged');
    }

    $stmt = $pdo->prepare("
        INSERT INTO acknowledgements
            (entity_type, entity_id, user_id, ack_type, ack_at)
        VALUES
            (:entity_type, :entity_id, :user_id, 'AGREED', NOW())
    ");
    $stmt->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
        ':user_id'     => $user_id,
    ]);

    $batch_key = date('YmdHis') . ':' . $user_id;

    try {
        notify_ack_agreed(
            $pdo,
            $hotel_id,
            $entity_type,
            $entity_id,
            $user_id,
            $batch_key
        );
    } catch (Throwable $ignore) {
        // Never fail ACK because notification insert failed
    }

    try {
        $uStmt = $pdo->prepare("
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
        $uStmt->execute([
            ':u' => $user_id,
            ':h' => $hotel_id,
        ]);
        $userRow = $uStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $byLabel = trim(
            (string)($userRow['full_name'] ?? '')
            . (empty($userRow['position_name']) ? '' : ' · ' . $userRow['position_name'])
        );

        $commentText = "Acknowledged (AGREED) by {$byLabel} for this assignment ";

        $cStmt = $pdo->prepare("
            INSERT INTO comments
                (hotel_id, entity_type, entity_id,source_type,user_id, preset_key, comment_text, parent_id, created_at, is_deleted)
            VALUES
                (:h, :et, :eid,'MNAR_SYSTEM' ,:uid, 'ACK_AGREED', :txt, NULL, NOW(), 0)
        ");
        $cStmt->execute([
            ':h'   => $hotel_id,
            ':et'  => $entity_type,
            ':eid' => $entity_id,
            ':uid' => $user_id,
            ':txt' => $commentText,
        ]);
    } catch (Throwable $ignore) {
        
    }

    json_ok([], 'Acknowledged successfully');

} catch (Throwable $e) {
    json_fail('Server error', [
        'error' => $e->getMessage()
    ]);
}