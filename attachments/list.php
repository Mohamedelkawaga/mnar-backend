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

function validate_attachment_entity(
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

    return false;
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    $entity_type = strtoupper(strv($_GET['entity_type'] ?? ''));
    $entity_id   = (int)($_GET['entity_id'] ?? 0);

    if ($entity_type === '' || $entity_id <= 0) {
        json_ok(['attachments' => []], 'OK');
    }

    $allowedTypes = [
        'GUEST_REQUEST',
        'HANDOVER',
        'INTERNAL_REQUEST',
        'MANAGER_INSTRUCTION',
        'DEPARTMENT_INSTRUCTION',
        'GUEST_SURVEY',
        'DISTRIBUTING_SHIFT',
        'GUEST_COMPLAINT',
    ];

    if (!in_array($entity_type, $allowedTypes, true)) {
        json_fail('Invalid entity_type', 400);
    }

    if (!validate_attachment_entity($pdo, $hotel_id, $user_id, $entity_type, $entity_id)) {
        json_fail('Entity not found or not allowed', 404);
    }

    $stmt = $pdo->prepare("
        SELECT
            a.attachment_id,
            a.entity_type,
            a.entity_id,
            a.uploaded_by,
            a.original_name,
            a.stored_name,
            a.file_path,
            a.thumb_path,
            a.mime_type,
            a.file_ext,
            a.file_size,
            a.uploaded_at,
            u.full_name AS uploaded_by_name,
            u.username AS uploaded_by_username
        FROM attachments a
        LEFT JOIN users u
            ON u.user_id = a.uploaded_by
        WHERE a.entity_type = :entity_type
          AND a.entity_id = :entity_id
          AND a.is_deleted = 0
        ORDER BY a.uploaded_at DESC, a.attachment_id DESC
    ");
    $stmt->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
    ]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $attachments = [];
    foreach ($rows as $row) {
        $attachments[] = [
            'attachment_id'       => (int)$row['attachment_id'],
            'entity_type'         => (string)$row['entity_type'],
            'entity_id'           => (int)$row['entity_id'],
            'uploaded_by'         => (int)$row['uploaded_by'],
            'uploaded_by_name'    => (string)($row['uploaded_by_name'] ?? ''),
            'uploaded_by_username'=> (string)($row['uploaded_by_username'] ?? ''),
            'original_name'       => (string)$row['original_name'],
            'stored_name'         => (string)$row['stored_name'],
            'file_path'           => (string)$row['file_path'],
            'thumb_path'          => $row['thumb_path'] !== null ? (string)$row['thumb_path'] : null,
            'mime_type'           => (string)$row['mime_type'],
            'file_ext'            => (string)$row['file_ext'],
            'file_size'           => (int)$row['file_size'],
            'uploaded_at'         => (string)$row['uploaded_at'],
        ];
    }

    json_ok([
        'attachments' => $attachments,
    ], 'OK');
} catch (Throwable $e) {
    json_fail('Server error', 500);
}