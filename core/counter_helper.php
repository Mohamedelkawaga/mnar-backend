<?php

declare(strict_types=1);

function counter_allowed_entity_types(): array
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
    ];
}

function counter_normalize_entity_type(string $entity_type): string
{
    return strtoupper(trim($entity_type));
}

function counter_empty_payload(): array
{
    return [
        'assignments_count' => 0,
        'comments_count' => 0,
        'ack_count' => 0,
        'attachments_count' => 0,
        'is_acked' => 0,
    ];
}

function counter_validate_entity_type(string $entity_type): string
{
    $entity_type = counter_normalize_entity_type($entity_type);

    if (!in_array($entity_type, counter_allowed_entity_types(), true)) {
        throw new InvalidArgumentException('Invalid entity_type');
    }

    return $entity_type;
}

function counter_build_placeholders(int $count): string
{
    if ($count <= 0) {
        throw new InvalidArgumentException('Invalid placeholders count');
    }

    return implode(',', array_fill(0, $count, '?'));
}

function counter_single(PDO $pdo, string $entity_type, int $entity_id, int $user_id): array
{
    $entity_type = counter_validate_entity_type($entity_type);

    if ($entity_id <= 0 || $user_id <= 0) {
        return counter_empty_payload();
    }

    $payload = counter_empty_payload();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM assignments
        WHERE entity_type = :entity_type
          AND entity_id = :entity_id
    ");
    $stmt->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
    ]);
    $payload['assignments_count'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM comments
        WHERE entity_type = :entity_type
          AND entity_id = :entity_id
          AND is_deleted = 0
    ");
    $stmt->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
    ]);
    $payload['comments_count'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM acknowledgements
        WHERE entity_type = :entity_type
          AND entity_id = :entity_id
    ");
    $stmt->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
    ]);
    $payload['ack_count'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM attachments
        WHERE entity_type = :entity_type
          AND entity_id = :entity_id
          AND is_deleted = 0
    ");
    $stmt->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
    ]);
    $payload['attachments_count'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT 1
        FROM acknowledgements
        WHERE entity_type = :entity_type
          AND entity_id = :entity_id
          AND user_id = :user_id
        LIMIT 1
    ");
    $stmt->execute([
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
        ':user_id'     => $user_id,
    ]);
    $payload['is_acked'] = $stmt->fetch(PDO::FETCH_ASSOC) ? 1 : 0;

    return $payload;
}

function counter_map(PDO $pdo, string $entity_type, array $entity_ids, int $user_id): array
{
    $entity_type = counter_validate_entity_type($entity_type);

    $entity_ids = array_values(array_unique(array_map('intval', $entity_ids)));
    $entity_ids = array_values(array_filter($entity_ids, static fn($id) => $id > 0));

    if (empty($entity_ids) || $user_id <= 0) {
        return [];
    }

    $map = [];
    foreach ($entity_ids as $entity_id) {
        $map[$entity_id] = counter_empty_payload();
    }

    $in = counter_build_placeholders(count($entity_ids));

    $stmt = $pdo->prepare("
        SELECT entity_id, COUNT(*) AS ccount
        FROM assignments
        WHERE entity_type = ?
          AND entity_id IN ($in)
        GROUP BY entity_id
    ");
    $stmt->execute(array_merge([$entity_type], $entity_ids));
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $entity_id = (int)$row['entity_id'];
        $map[$entity_id]['assignments_count'] = (int)$row['ccount'];
    }

    $stmt = $pdo->prepare("
        SELECT entity_id, COUNT(*) AS ccount
        FROM comments
        WHERE entity_type = ?
          AND entity_id IN ($in)
          AND is_deleted = 0
        GROUP BY entity_id
    ");
    $stmt->execute(array_merge([$entity_type], $entity_ids));
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $entity_id = (int)$row['entity_id'];
        $map[$entity_id]['comments_count'] = (int)$row['ccount'];
    }

    $stmt = $pdo->prepare("
        SELECT entity_id, COUNT(*) AS acount
        FROM acknowledgements
        WHERE entity_type = ?
          AND entity_id IN ($in)
        GROUP BY entity_id
    ");
    $stmt->execute(array_merge([$entity_type], $entity_ids));
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $entity_id = (int)$row['entity_id'];
        $map[$entity_id]['ack_count'] = (int)$row['acount'];
    }

    $stmt = $pdo->prepare("
        SELECT entity_id, COUNT(*) AS tcount
        FROM attachments
        WHERE entity_type = ?
          AND entity_id IN ($in)
          AND is_deleted = 0
        GROUP BY entity_id
    ");
    $stmt->execute(array_merge([$entity_type], $entity_ids));
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $entity_id = (int)$row['entity_id'];
        $map[$entity_id]['attachments_count'] = (int)$row['tcount'];
    }

    $stmt = $pdo->prepare("
        SELECT entity_id
        FROM acknowledgements
        WHERE entity_type = ?
          AND entity_id IN ($in)
          AND user_id = ?
        GROUP BY entity_id
    ");
    $stmt->execute(array_merge([$entity_type], $entity_ids, [$user_id]));
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $entity_id = (int)$row['entity_id'];
        $map[$entity_id]['is_acked'] = 1;
    }

    return $map;
}