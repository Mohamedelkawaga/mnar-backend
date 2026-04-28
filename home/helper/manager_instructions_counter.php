<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function normalize_role(string $role): string
{
    $role = strtoupper(trim($role));
    $role = str_replace(['-', ' '], '_', $role);
    return $role;
}

function is_gm_role(string $role): bool
{
    $role = normalize_role($role);
    return in_array($role, ['GM', 'GENERAL_MANAGER'], true);
}

function is_manager_role(string $role): bool
{
    $role = normalize_role($role);
    return $role === 'MANAGER';
}

function is_allowed_role(string $role): bool
{
    return is_gm_role($role) || is_manager_role($role);
}

function fetch_user_role(PDO $pdo, int $user_id): string
{
    $stmt = $pdo->prepare("
        SELECT role
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$user_id]);

    $role = $stmt->fetchColumn();
    return normalize_role((string)($role ?? ''));
}

function fetch_count(PDO $pdo, string $sql, array $params): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function count_new_active_instructions(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM instructions_managers im
        WHERE im.hotel_id = ?
          AND im.is_archived = 0
          AND DATE(im.created_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function count_unread_instructions(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM instructions_managers im
        WHERE im.hotel_id = ?
          AND im.is_archived = 0
          AND NOT EXISTS (
                SELECT 1
                FROM acknowledgements ack
                WHERE ack.entity_type = 'MANAGER_INSTRUCTION'
                  AND ack.entity_id = im.instr_m_id
                  AND ack.user_id = ?
                  AND ack.ack_type = 'SEEN'
          )
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
}

function count_attachments_count(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM attachments att
        INNER JOIN instructions_managers im
            ON im.instr_m_id = att.entity_id
           AND im.hotel_id = ?
           AND im.is_archived = 0
        WHERE att.entity_type = 'MANAGER_INSTRUCTION'
          AND IFNULL(att.is_deleted, 0) = 0
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function count_un_acked_instructions(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM instructions_managers im
        WHERE im.hotel_id = ?
          AND im.is_archived = 0
          AND NOT EXISTS (
                SELECT 1
                FROM acknowledgements ack
                WHERE ack.entity_type = 'MANAGER_INSTRUCTION'
                  AND ack.entity_id = im.instr_m_id
                  AND ack.user_id = ?
                  AND ack.ack_type = 'AGREED'
          )
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $role = fetch_user_role($pdo, $user_id);
    if ($role === '') {
        json_fail('Unauthorized', 401);
    }

    if (!is_allowed_role($role)) {
        json_fail('Unauthorized', 403);
    }

    json_ok([
        'new_active_instructions' => count_new_active_instructions($pdo, $hotel_id),
        'unread_instructions' => count_unread_instructions($pdo, $hotel_id, $user_id),
        'attachments_count' => count_attachments_count($pdo, $hotel_id),
        'un_acked_instructions' => count_un_acked_instructions($pdo, $hotel_id, $user_id),
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}