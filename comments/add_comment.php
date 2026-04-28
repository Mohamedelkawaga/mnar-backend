<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/_helper.php';

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
    if (!is_array($data)) {
        json_fail('Invalid JSON data', 400);
    }

    $entity_type  = strtoupper(comment_strv($data['entity_type'] ?? ''));
    $entity_id    = (int)($data['entity_id'] ?? 0);
    $comment_text = comment_strv($data['comment_text'] ?? '');
    $preset_key   = comment_strv($data['preset_key'] ?? '');
    $parent_id    = isset($data['parent_id']) && (int)$data['parent_id'] > 0 ? (int)$data['parent_id'] : null;

    if ($entity_type === '') {
        json_fail('entity_type is required', 400);
    }

    if ($entity_id <= 0) {
        json_fail('entity_id is required', 400);
    }

    if ($comment_text === '' && $preset_key === '') {
        json_fail('comment_text or preset_key is required', 400);
    }

    $allowed_entity_types = comment_allowed_entity_types();
    if (!in_array($entity_type, $allowed_entity_types, true)) {
        json_fail('Invalid entity_type', 400);
    }

    $stmt = $pdo->prepare("
        SELECT user_id
        FROM users
        WHERE user_id = :uid
          AND hotel_id = :hid
          AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([
        ':uid' => $user_id,
        ':hid' => $hotel_id,
    ]);
    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        json_fail('Unauthorized', 401);
    }

    if (!validate_comment_entity_access($pdo, $hotel_id, $user_id, $entity_type, $entity_id)) {
        json_fail('Entity not found or not allowed', 404);
    }

    if ($parent_id !== null) {
        $stmt = $pdo->prepare("
            SELECT comment_id
            FROM comments
            WHERE comment_id = :parent_id
              AND entity_type = :entity_type
              AND entity_id = :entity_id
              AND hotel_id = :hotel_id
              AND is_deleted = 0
            LIMIT 1
        ");
        $stmt->execute([
            ':parent_id'   => $parent_id,
            ':entity_type' => $entity_type,
            ':entity_id'   => $entity_id,
            ':hotel_id'    => $hotel_id,
        ]);

        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid parent comment', 400);
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO comments
        (
            entity_type,
            entity_id,
            hotel_id,
            user_id,
            parent_id,
            preset_key,
            comment_text,
            created_at,
            is_deleted
        )
        VALUES
        (
            :entity_type,
            :entity_id,
            :hotel_id,
            :user_id,
            :parent_id,
            :preset_key,
            :comment_text,
            NOW(),
            0
        )
    ");

    $stmt->execute([
        ':entity_type'  => $entity_type,
        ':entity_id'    => $entity_id,
        ':hotel_id'     => $hotel_id,
        ':user_id'      => $user_id,
        ':parent_id'    => $parent_id,
        ':preset_key'   => ($preset_key === '' ? null : $preset_key),
        ':comment_text' => ($comment_text === '' ? null : $comment_text),
    ]);

    $comment_id = (int)$pdo->lastInsertId();

    $stmt2 = $pdo->prepare("
        SELECT created_at
        FROM comments
        WHERE comment_id = :cid
        LIMIT 1
    ");
    $stmt2->execute([
        ':cid' => $comment_id,
    ]);
    $row = $stmt2->fetch(PDO::FETCH_ASSOC);

    try {
        $batch_key = date('YmdHis') . ':' . $user_id . ':' . $comment_id;
        notify_comment_added(
            $pdo,
            $hotel_id,
            $entity_type,
            $entity_id,
            $user_id,
            $parent_id,
            $comment_text,
            $batch_key
        );
    } catch (Throwable $ignore) {
        // Never fail comment insert because notification insert failed.
    }

    json_ok([
        'comment_id'  => $comment_id,
        'entity_type' => $entity_type,
        'entity_id'   => $entity_id,
        'hotel_id'    => $hotel_id,
        'user_id'     => $user_id,
        'parent_id'   => $parent_id,
        'preset_key'  => ($preset_key === '' ? null : $preset_key),
        'created_at'  => $row['created_at'] ?? null,
    ], 'Comment added');

} catch (Throwable $e) {
    json_fail('Server error', 500);
}