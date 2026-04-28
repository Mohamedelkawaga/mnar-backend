<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $attachment_id = (int)($data['attachment_id'] ?? 0);

    if ($attachment_id <= 0) {
        json_fail('Invalid attachment_id', 400);
    }

    $stmt = $pdo->prepare("
        SELECT a.attachment_id, a.entity_type, a.entity_id, dr.hotel_id
        FROM attachments a
        INNER JOIN daily_reports dr
            ON dr.dr_id = a.entity_id
           AND a.entity_type = 'DAILY_REPORT'
        WHERE a.attachment_id = :attachment_id
          AND a.is_deleted = 0
          AND dr.hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':attachment_id' => $attachment_id,
        ':hotel_id'      => $hotel_id,
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_fail('Attachment not found', 404);
    }

    $stmt = $pdo->prepare("
        UPDATE attachments
        SET
            is_deleted = 1,
            deleted_at = NOW(),
            deleted_by = :deleted_by
        WHERE attachment_id = :attachment_id
        LIMIT 1
    ");
    $stmt->execute([
        ':deleted_by'    => $user_id,
        ':attachment_id' => $attachment_id,
    ]);

    json_ok([
        'attachment_id' => $attachment_id,
    ], 'Deleted successfully');
} catch (Throwable $e) {
    json_fail('Server error', 500);
}