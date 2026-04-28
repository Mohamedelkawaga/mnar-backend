<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/_helpers.php';

$writtenFilePaths = [];

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    $entity_type = strtoupper(attachment_strv($_POST['entity_type'] ?? ''));
    $entity_id   = (int)($_POST['entity_id'] ?? 0);

    if ($entity_type === '' || $entity_id <= 0) {
        json_fail('entity_type and entity_id are required', 400);
    }

    $allowedTypes = attachment_allowed_entity_types();
    if (!in_array($entity_type, $allowedTypes, true)) {
           json_fail('Invalid entity_type: ' . $entity_type . ' | allowed: ' . implode(',', $allowedTypes), 400);
    }

    if (!validate_attachment_entity_access($pdo, $hotel_id, $user_id, $entity_type, $entity_id)) {
        json_fail('Entity not found or not allowed', 404);
    }

    if (!isset($_FILES['files']) || !is_array($_FILES['files'])) {
        json_fail('files is required', 400);
    }

    $uploadedFiles = normalize_uploaded_files_array($_FILES['files']);
    $preparedFiles = prepare_uploaded_attachments($uploadedFiles);

    $dirData   = ensure_attachments_target_dir();
    $datePath  = (string)$dirData['date_path'];
    $targetDir = (string)$dirData['target_dir'];

    $pdo->beginTransaction();

    $savedAttachments = [];
    $uploadedNames    = [];

    foreach ($preparedFiles as $preparedFile) {
        $storedName = bin2hex(random_bytes(16)) . '.' . $preparedFile['file_ext'];
        $targetPath = $targetDir . DIRECTORY_SEPARATOR . $storedName;

        if (!move_uploaded_file($preparedFile['tmp_path'], $targetPath)) {
            throw new RuntimeException('Failed to move uploaded file');
        }

        $writtenFilePaths[] = $targetPath;

        $relativeFilePath = trim(ATTACHMENTS_BASE_URL, '/\\') . '/' . $datePath . '/' . $storedName;

        $stmt = $pdo->prepare("
            INSERT INTO attachments
            (
                entity_type,
                entity_id,
                uploaded_by,
                original_name,
                stored_name,
                file_path,
                thumb_path,
                mime_type,
                file_ext,
                file_size,
                is_deleted,
                uploaded_at,
                deleted_at,
                deleted_by
            )
            VALUES
            (
                :entity_type,
                :entity_id,
                :uploaded_by,
                :original_name,
                :stored_name,
                :file_path,
                NULL,
                :mime_type,
                :file_ext,
                :file_size,
                0,
                NOW(),
                NULL,
                NULL
            )
        ");
        $stmt->execute([
            ':entity_type'   => $entity_type,
            ':entity_id'     => $entity_id,
            ':uploaded_by'   => $user_id,
            ':original_name' => $preparedFile['original_name'],
            ':stored_name'   => $storedName,
            ':file_path'     => $relativeFilePath,
            ':mime_type'     => $preparedFile['mime_type'],
            ':file_ext'      => $preparedFile['file_ext'],
            ':file_size'     => $preparedFile['file_size'],
        ]);

        $attachmentId = (int)$pdo->lastInsertId();

        $savedAttachments[] = [
            'attachment_id' => $attachmentId,
            'entity_type'   => $entity_type,
            'entity_id'     => $entity_id,
            'uploaded_by'   => $user_id,
            'original_name' => $preparedFile['original_name'],
            'stored_name'   => $storedName,
            'file_path'     => $relativeFilePath,
            'thumb_path'    => null,
            'mime_type'     => $preparedFile['mime_type'],
            'file_ext'      => $preparedFile['file_ext'],
            'file_size'     => $preparedFile['file_size'],
        ];

        $uploadedNames[] = $preparedFile['original_name'];
    }

    try {
        $batch_key = date('YmdHis') . ':' . $user_id . ':' . count($savedAttachments);
        notify_new_attachment(
            $pdo,
            $hotel_id,
            $entity_type,
            $entity_id,
            $user_id,
            count($savedAttachments),
            $uploadedNames[0] ?? '',
            $batch_key
        );
    } catch (Throwable $ignore) {
        // Never fail upload because notification insert failed.
    }

    $pdo->commit();

    json_ok([
        'uploaded_count' => count($savedAttachments),
        'attachments'    => $savedAttachments,
    ], 'Uploaded successfully');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    cleanup_uploaded_files($writtenFilePaths);

   json_fail($e->getMessage(), 500);
}