<?php

declare(strict_types=1);

const ATTACHMENTS_BASE_DIR = __DIR__ . '/../uploads/attachments';
const ATTACHMENTS_BASE_URL = 'uploads/attachments';
const ATTACHMENTS_MAX_SIZE = 20 * 1024 * 1024;
const ATTACHMENTS_MAX_FILES = 5;

function attachment_strv($v): string
{
    return trim((string)($v ?? ''));
}

function attachment_allowed_entity_types(): array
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

function validate_attachment_entity_access(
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

function fetch_attachment_creator_user_id(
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

function fetch_attachment_assigned_users(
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

function notify_new_attachment(
    PDO $pdo,
    int $hotel_id,
    string $entity_type,
    int $entity_id,
    int $actor_user_id,
    int $files_count,
    string $first_file_name,
    string $batch_key
): void {
    $recipientIds = [];

    $creatorUserId = fetch_attachment_creator_user_id($pdo, $hotel_id, $entity_type, $entity_id);
    if ($creatorUserId > 0 && $creatorUserId !== $actor_user_id) {
        $recipientIds[$creatorUserId] = true;
    }

    foreach (fetch_attachment_assigned_users($pdo, $hotel_id, $entity_type, $entity_id) as $uid) {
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

    $title = 'New Attachment';
    $body = $files_count === 1
        ? "{$actorName} uploaded attachment: {$first_file_name}"
        : "{$actorName} uploaded {$files_count} attachments.";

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
            'NEW_ATTACHMENT'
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
            ':event_key'     => 'NEW_ATTACHMENT:' . $entity_type . ':' . $entity_id . ':' . $recipientUserId . ':' . $batch_key,
        ]);
    }
}

function normalize_uploaded_files_array(array $filesInput): array
{
    if (!isset($filesInput['name'])) {
        return [];
    }

    if (!is_array($filesInput['name'])) {
        return [$filesInput];
    }

    $files = [];
    $count = count($filesInput['name']);

    for ($i = 0; $i < $count; $i++) {
        $files[] = [
            'name'     => $filesInput['name'][$i] ?? '',
            'type'     => $filesInput['type'][$i] ?? '',
            'tmp_name' => $filesInput['tmp_name'][$i] ?? '',
            'error'    => $filesInput['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $filesInput['size'][$i] ?? 0,
        ];
    }

    return $files;
}

function attachment_allowed_extensions(): array
{
    return ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
}

function attachment_allowed_mime_types(): array
{
    return [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];
}

function prepare_uploaded_attachments(array $uploadedFiles): array
{
    if (empty($uploadedFiles)) {
        throw new RuntimeException('No files uploaded');
    }

    if (count($uploadedFiles) > ATTACHMENTS_MAX_FILES) {
        throw new RuntimeException('Maximum 5 files allowed per request');
    }

    $allowedExts = attachment_allowed_extensions();
    $allowedMimeTypes = attachment_allowed_mime_types();
    $preparedFiles = [];

    foreach ($uploadedFiles as $file) {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('One of the uploaded files failed');
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('Invalid uploaded file');
        }

        $fileSize = (int)($file['size'] ?? 0);
        if ($fileSize <= 0) {
            throw new RuntimeException('One of the files is empty');
        }

        if ($fileSize > ATTACHMENTS_MAX_SIZE) {
            throw new RuntimeException('One of the files is too large');
        }

        $originalName = basename((string)($file['name'] ?? 'file'));
        if ($originalName === '') {
            $originalName = 'file';
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, $allowedExts, true)) {
            throw new RuntimeException('Only images and PDF files are allowed');
        }

        if (strlen($ext) > 10) {
            $ext = substr($ext, 0, 10);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = (string)($finfo->file($tmpPath) ?: 'application/octet-stream');

        if (!in_array($mimeType, $allowedMimeTypes, true)) {
            throw new RuntimeException('Only images and PDF files are allowed');
        }

        $preparedFiles[] = [
            'tmp_path'      => $tmpPath,
            'file_size'     => $fileSize,
            'original_name' => $originalName,
            'file_ext'      => $ext,
            'mime_type'     => $mimeType,
        ];
    }

    return $preparedFiles;
}

function ensure_attachments_target_dir(): array
{
    $datePath = date('Y/m');
    $targetDir = rtrim(ATTACHMENTS_BASE_DIR, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $datePath);

    if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
        throw new RuntimeException('Failed to create upload directory');
    }

    return [
        'date_path'  => $datePath,
        'target_dir' => $targetDir,
    ];
}

function cleanup_uploaded_files(array $absolutePaths): void
{
    foreach ($absolutePaths as $path) {
        $path = trim((string)$path);
        if ($path !== '' && is_file($path)) {
            @unlink($path);
        }
    }
}