<?php

declare(strict_types=1);

function comment_strv($v): string
{
    return trim((string)($v ?? ''));
}

function comment_allowed_entity_types(): array
{
    return [
        'GUEST_REQUEST',
        'HANDOVER',
        'INTERNAL_REQUEST',
        'MANAGER_INSTRUCTION',
        'DEPARTMENT_INSTRUCTION',
        'GUEST_SURVEY',
        'DISTRIBUTING_SHIFT',
        'GUEST_COMPLAINT',
        'DAILY_REPORT',
    ];
}

function validate_comment_entity_access(
    PDO $pdo,
    int $hotel_id,
    int $user_id,
    string $entity_type,
    int $entity_id
): bool {
    if ($entity_type === 'GUEST_REQUEST') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM guest_requests gr
            INNER JOIN rooms r
                ON r.room_id = gr.room_id
            WHERE gr.req_id = :id
              AND r.hotel_id = :hotel_id
              AND (
                    gr.created_by = :user_id
                    OR EXISTS (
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
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
            ':user_id'  => $user_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    if ($entity_type === 'HANDOVER') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM handover_tasks
            WHERE task_id = :id
              AND hotel_id = :hotel_id
        ");
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    if ($entity_type === 'INTERNAL_REQUEST') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM internal_requests
            WHERE ir_id = :id
              AND hotel_id = :hotel_id
        ");
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    if ($entity_type === 'MANAGER_INSTRUCTION') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM instructions_managers
            WHERE instr_m_id = :id
              AND hotel_id = :hotel_id
        ");
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    if ($entity_type === 'DEPARTMENT_INSTRUCTION') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM instructions_for_departments
            WHERE instr_d_id = :id
              AND hotel_id = :hotel_id
        ");
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    if ($entity_type === 'GUEST_SURVEY') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM gc_surveys
            WHERE GCS_ID = :id
              AND GCS_HOTEL_ID = :hotel_id
        ");
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    if ($entity_type === 'DISTRIBUTING_SHIFT') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM assignments
            WHERE entity_type = 'DISTRIBUTING_SHIFT'
              AND entity_id = :id
              AND hotel_id = :hotel_id
        ");
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    if ($entity_type === 'GUEST_COMPLAINT') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM guest_complaint
            WHERE complaint_id = :id
              AND hotel_id = :hotel_id
        ");
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    if ($entity_type === 'DAILY_REPORT') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM daily_reports
            WHERE dr_id = :id
              AND hotel_id = :hotel_id
        ");
        $stmt->execute([
            ':id'       => $entity_id,
            ':hotel_id' => $hotel_id,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    return false;
}

function fetch_comment_creator_user_id(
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
            break;

        case 'HANDOVER':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM handover_tasks
                WHERE task_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            break;

        case 'INTERNAL_REQUEST':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM internal_requests
                WHERE ir_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            break;

        case 'MANAGER_INSTRUCTION':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM instructions_managers
                WHERE instr_m_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            break;

        case 'DEPARTMENT_INSTRUCTION':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM instructions_for_departments
                WHERE instr_d_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            break;

        case 'GUEST_SURVEY':
            $stmt = $pdo->prepare("
                SELECT GCS_ENTERED_BY
                FROM gc_surveys
                WHERE GCS_ID = :id
                  AND GCS_HOTEL_ID = :hotel_id
                LIMIT 1
            ");
            break;

        case 'GUEST_COMPLAINT':
            $stmt = $pdo->prepare("
                SELECT created_by
                FROM guest_complaint
                WHERE complaint_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            break;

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
            break;

        case 'DAILY_REPORT':
            $stmt = $pdo->prepare("
                SELECT user_id
                FROM daily_reports
                WHERE dr_id = :id
                  AND hotel_id = :hotel_id
                LIMIT 1
            ");
            break;

        default:
            return 0;
    }

    $stmt->execute([
        ':id'       => $entity_id,
        ':hotel_id' => $hotel_id,
    ]);

    return (int)$stmt->fetchColumn();
}

function fetch_comment_assigned_users(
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

function fetch_comment_parent_owner_user_id(PDO $pdo, int $comment_id): int
{
    $stmt = $pdo->prepare("
        SELECT user_id
        FROM comments
        WHERE comment_id = :comment_id
          AND is_deleted = 0
        LIMIT 1
    ");
    $stmt->execute([
        ':comment_id' => $comment_id,
    ]);

    return (int)$stmt->fetchColumn();
}

function notify_comment_added(
    PDO $pdo,
    int $hotel_id,
    string $entity_type,
    int $entity_id,
    int $actor_user_id,
    ?int $parent_id,
    string $comment_text,
    string $batch_key
): void {
    $recipientIds = [];

    $creatorUserId = fetch_comment_creator_user_id($pdo, $hotel_id, $entity_type, $entity_id);
    if ($creatorUserId > 0 && $creatorUserId !== $actor_user_id) {
        $recipientIds[$creatorUserId] = true;
    }

    foreach (fetch_comment_assigned_users($pdo, $hotel_id, $entity_type, $entity_id) as $uid) {
        if ($uid > 0 && $uid !== $actor_user_id) {
            $recipientIds[$uid] = true;
        }
    }

    $notifType = 'NEW_COMMENT';
    $title = 'New Comment';

    if ($parent_id !== null && $parent_id > 0) {
        $parentOwnerId = fetch_comment_parent_owner_user_id($pdo, $parent_id);
        if ($parentOwnerId > 0 && $parentOwnerId !== $actor_user_id) {
            $recipientIds[$parentOwnerId] = true;
        }
        $notifType = 'REPLIED';
        $title = 'New Reply';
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

    $bodyText = $comment_text !== '' ? mb_substr($comment_text, 0, 120) : 'Preset comment';
    $body = $parent_id !== null && $parent_id > 0
        ? "{$actorName} replied: {$bodyText}"
        : "{$actorName} added a comment: {$bodyText}";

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
            :notif_type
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
            ':event_key'     => $notifType . ':' . $entity_type . ':' . $entity_id . ':' . $recipientUserId . ':' . $batch_key,
            ':notif_type'    => $notifType,
        ]);
    }
}