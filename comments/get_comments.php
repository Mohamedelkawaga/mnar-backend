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

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $raw  = (string)file_get_contents('php://input');
    $body = [];

    if (trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $body = $decoded;
        } else {
            json_fail('Invalid JSON body', 400);
        }
    }

    $entity_type = strtoupper(strv($body['entity_type'] ?? ($_GET['entity_type'] ?? '')));
    $entity_id   = (int)($body['entity_id'] ?? ($_GET['entity_id'] ?? 0));
    $lang        = strtolower(strv($body['lang'] ?? ($_GET['lang'] ?? 'en')));

    if ($lang !== 'ar') {
        $lang = 'en';
    }

    if ($entity_type === '') {
        json_fail('entity_type is required', 400);
    }

    if ($entity_id <= 0) {
        json_fail('entity_id is required', 400);
    }

    $allowed_entity_types = [
        'GUEST_REQUEST',
        'HANDOVER',
        'INTERNAL_REQUEST',
        'MANAGER_INSTRUCTION',
        'DEPARTMENT_INSTRUCTION',
        'GUEST_SURVEY',
        'DISTRIBUTING_SHIFT',
        'GUEST_COMPLAINT',
    ];

    if (!in_array($entity_type, $allowed_entity_types, true)) {
        json_fail('Invalid entity_type', 400);
    }

    if ($entity_type === 'GUEST_REQUEST') {
        $stmt = $pdo->prepare("
            SELECT req_id
            FROM guest_requests
            WHERE req_id = :eid
              AND hotel_id = :hid
            LIMIT 1
        ");
        $stmt->execute([
            ':eid' => $entity_id,
            ':hid' => $hotel_id,
        ]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid entity', 400);
        }
    } elseif ($entity_type === 'HANDOVER') {
        $stmt = $pdo->prepare("
            SELECT task_id
            FROM handover_tasks
            WHERE task_id = :eid
              AND hotel_id = :hid
            LIMIT 1
        ");
        $stmt->execute([
            ':eid' => $entity_id,
            ':hid' => $hotel_id,
        ]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid entity', 400);
        }
    } elseif ($entity_type === 'INTERNAL_REQUEST') {
        $stmt = $pdo->prepare("
            SELECT ir_id
            FROM internal_requests
            WHERE ir_id = :eid
              AND hotel_id = :hid
            LIMIT 1
        ");
        $stmt->execute([
            ':eid' => $entity_id,
            ':hid' => $hotel_id,
        ]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid entity', 400);
        }
    } elseif ($entity_type === 'MANAGER_INSTRUCTION') {
        $stmt = $pdo->prepare("
            SELECT instr_m_id
            FROM instructions_managers
            WHERE instr_m_id = :eid
              AND hotel_id = :hid
            LIMIT 1
        ");
        $stmt->execute([
            ':eid' => $entity_id,
            ':hid' => $hotel_id,
        ]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid entity', 400);
        }
    } elseif ($entity_type === 'DEPARTMENT_INSTRUCTION') {
        $stmt = $pdo->prepare("
            SELECT instr_d_id
            FROM instructions_for_departments
            WHERE instr_d_id = :eid
              AND hotel_id = :hid
            LIMIT 1
        ");
        $stmt->execute([
            ':eid' => $entity_id,
            ':hid' => $hotel_id,
        ]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid entity', 400);
        }
    } elseif ($entity_type === 'GUEST_SURVEY') {
        $stmt = $pdo->prepare("
            SELECT GCS_ID
            FROM gc_surveys
            WHERE GCS_ID = :eid
              AND GCS_HOTEL_ID = :hid
            LIMIT 1
        ");
        $stmt->execute([
            ':eid' => $entity_id,
            ':hid' => $hotel_id,
        ]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid entity', 400);
        }
    } elseif ($entity_type === 'DISTRIBUTING_SHIFT') {
        $stmt = $pdo->prepare("
            SELECT id
            FROM assignments
            WHERE entity_type = 'DISTRIBUTING_SHIFT'
              AND entity_id = :eid
              AND hotel_id = :hid
            LIMIT 1
        ");
        $stmt->execute([
            ':eid' => $entity_id,
            ':hid' => $hotel_id,
        ]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid entity', 400);
        }
    } elseif ($entity_type === 'GUEST_COMPLAINT') {
        $stmt = $pdo->prepare("
            SELECT complaint_id
            FROM guest_complaint
            WHERE complaint_id = :eid
              AND hotel_id = :hid
            LIMIT 1
        ");
        $stmt->execute([
            ':eid' => $entity_id,
            ':hid' => $hotel_id,
        ]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            json_fail('Invalid entity', 400);
        }
    }

    $label_col = ($lang === 'ar') ? 'label_ar' : 'label_en';

    $qComments = $pdo->prepare("
        SELECT
            c.comment_id,
            c.entity_type,
            c.entity_id,
            c.source_type,
            c.hotel_id,
            c.user_id,
            c.parent_id,
            c.preset_key,
            c.comment_text,
            c.created_at,

            u.full_name,
            u.username,
            u.role,

            d.dep_name,
            p.position_name,

            cp.$label_col AS preset_label
        FROM comments c
        LEFT JOIN users u
            ON u.user_id = c.user_id
           AND u.hotel_id = c.hotel_id
        LEFT JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = c.hotel_id
           AND ud.is_primary = 1
        LEFT JOIN departments d
            ON d.dep_id = ud.dep_id
        LEFT JOIN positions p
            ON p.position_id = ud.position_id
        LEFT JOIN comment_presets cp
            ON cp.preset_key COLLATE utf8mb4_unicode_ci
               = c.preset_key COLLATE utf8mb4_unicode_ci
           AND cp.entity_type COLLATE utf8mb4_unicode_ci
               = c.entity_type COLLATE utf8mb4_unicode_ci
           AND cp.role COLLATE utf8mb4_unicode_ci
               = u.role COLLATE utf8mb4_unicode_ci
           AND cp.is_active = 1
        WHERE c.entity_type COLLATE utf8mb4_unicode_ci = :entity_type COLLATE utf8mb4_unicode_ci
          AND c.entity_id = :entity_id
          AND c.hotel_id = :hotel_id
          AND c.is_deleted = 0
        ORDER BY c.created_at ASC, c.comment_id ASC
    ");

    $qComments->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
        ':hotel_id'    => $hotel_id,
    ]);

    $commentRows = $qComments->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $timeline = [];

    foreach ($commentRows as $r) {
        $preset_key   = $r['preset_key'] ?? null;
        $comment_text = $r['comment_text'] ?? null;
        $preset_label = $r['preset_label'] ?? null;

        $final_text = '';
        if (is_string($comment_text) && trim($comment_text) !== '') {
            $final_text = $comment_text;
        } elseif (is_string($preset_label) && trim($preset_label) !== '') {
            $final_text = $preset_label;
        }

        $sourceType = strtoupper((string)($r['source_type'] ?? 'USER'));

        $fullName = '';
        $username = '';
        $roleName = '';
        $depName = '';
        $positionName = '';

        if ($sourceType === 'MNAR_SYSTEM') {
            $fullName = 'Mnar System Log';
            $roleName = 'MNAR_SYSTEM';
        } else {
            $fullName = (string)($r['full_name'] ?? '');
            $username = (string)($r['username'] ?? '');
            $roleName = (string)($r['role'] ?? '');
            $depName = (string)($r['dep_name'] ?? '');
            $positionName = (string)($r['position_name'] ?? '');
        }

        $timeline[] = [
            'item_type'      => 'COMMENT',
            'comment_id'     => (int)$r['comment_id'],
            'attachment_id'  => null,
            'entity_type'    => (string)$r['entity_type'],
            'entity_id'      => (int)$r['entity_id'],
            'source_type'    => $sourceType,
            'user_id'        => isset($r['user_id']) ? (int)$r['user_id'] : null,
            'full_name'      => $fullName,
            'username'       => $username,
            'role'           => $roleName,
            'dep_name'       => $depName,
            'position_name'  => $positionName,
            'parent_id'      => isset($r['parent_id']) ? (int)$r['parent_id'] : null,
            'preset_key'     => $preset_key !== null ? (string)$preset_key : null,
            'comment_text'   => $final_text,
            'original_name'  => null,
            'stored_name'    => null,
            'file_path'      => null,
            'thumb_path'     => null,
            'mime_type'      => null,
            'file_ext'       => null,
            'file_size'      => null,
            'created_at'     => (string)($r['created_at'] ?? ''),
            'replies'        => [],
        ];
    }

    $qAttachments = $pdo->prepare("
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

            u.full_name,
            u.username,
            u.role,

            d.dep_name,
            p.position_name
        FROM attachments a
        LEFT JOIN users u
            ON u.user_id = a.uploaded_by
           AND u.hotel_id = :hotel_id
        LEFT JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = :hotel_id
           AND ud.is_primary = 1
        LEFT JOIN departments d
            ON d.dep_id = ud.dep_id
        LEFT JOIN positions p
            ON p.position_id = ud.position_id
        WHERE a.entity_type COLLATE utf8mb4_unicode_ci = :entity_type COLLATE utf8mb4_unicode_ci
          AND a.entity_id = :entity_id
          AND a.is_deleted = 0
        ORDER BY a.uploaded_at ASC, a.attachment_id ASC
    ");

    $qAttachments->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
        ':hotel_id'    => $hotel_id,
    ]);

    $attachmentRows = $qAttachments->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($attachmentRows as $r) {
        $timeline[] = [
            'item_type'      => 'ATTACHMENT',
            'comment_id'     => null,
            'attachment_id'  => (int)$r['attachment_id'],
            'entity_type'    => (string)$r['entity_type'],
            'entity_id'      => (int)$r['entity_id'],
            'source_type'    => 'USER',
            'user_id'        => isset($r['uploaded_by']) ? (int)$r['uploaded_by'] : null,
            'full_name'      => (string)($r['full_name'] ?? ''),
            'username'       => (string)($r['username'] ?? ''),
            'role'           => (string)($r['role'] ?? ''),
            'dep_name'       => (string)($r['dep_name'] ?? ''),
            'position_name'  => (string)($r['position_name'] ?? ''),
            'parent_id'      => null,
            'preset_key'     => null,
            'comment_text'   => '',
            'original_name'  => (string)($r['original_name'] ?? ''),
            'stored_name'    => (string)($r['stored_name'] ?? ''),
            'file_path'      => (string)($r['file_path'] ?? ''),
            'thumb_path'     => $r['thumb_path'] !== null ? (string)$r['thumb_path'] : null,
            'mime_type'      => (string)($r['mime_type'] ?? ''),
            'file_ext'       => (string)($r['file_ext'] ?? ''),
            'file_size'      => isset($r['file_size']) ? (int)$r['file_size'] : 0,
            'created_at'     => (string)($r['uploaded_at'] ?? ''),
            'replies'        => [],
        ];
    }

    usort($timeline, static function (array $a, array $b): int {
        $cmp = strcmp((string)$a['created_at'], (string)$b['created_at']);
        if ($cmp !== 0) {
            return $cmp;
        }

        $aId = (int)($a['comment_id'] ?? $a['attachment_id'] ?? 0);
        $bId = (int)($b['comment_id'] ?? $b['attachment_id'] ?? 0);

        return $aId <=> $bId;
    });

    json_ok([
        'timeline' => $timeline,
    ], 'OK');
} catch (Throwable $e) {
    json_fail('Server error', 500);
}