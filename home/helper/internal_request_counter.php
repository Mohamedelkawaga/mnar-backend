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

function fetch_user_role(PDO $pdo, int $user_id): string
{
    $stmt = $pdo->prepare("
        SELECT role
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$user_id]);

    return normalize_role((string)($stmt->fetchColumn() ?: ''));
}

function fetch_user_department_ids(PDO $pdo, int $hotel_id, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT dep_id
        FROM users_departments
        WHERE hotel_id = ?
          AND user_id = ?
          AND dep_id > 1
        ORDER BY dep_id ASC
    ");
    $stmt->execute([$hotel_id, $user_id]);

    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $rows = array_values(array_unique(array_map('intval', $rows)));

    return array_values(array_filter($rows, static fn($id) => $id > 1));
}

function build_placeholders(int $count): string
{
    if ($count <= 0) {
        throw new InvalidArgumentException('Invalid placeholders count');
    }

    return implode(',', array_fill(0, $count, '?'));
}

function fetch_count(PDO $pdo, string $sql, array $params): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function count_department_open_rows(PDO $pdo, int $hotel_id, array $dep_ids): int
{
    if (empty($dep_ids)) {
        return 0;
    }

    $ph = build_placeholders(count($dep_ids));

    $sql = "
        SELECT COUNT(*)
        FROM internal_request_departments ird
        INNER JOIN internal_requests ir
            ON ir.ir_id = ird.ir_id
           AND ir.hotel_id = ?
        WHERE ird.dep_id IN ($ph)
          AND ird.status IN ('NEW', 'PENDING')
          AND ir.status <> 'CANCELED'
    ";

    $params = array_merge([$hotel_id], $dep_ids);
    return fetch_count($pdo, $sql, $params);
}

function count_created_requests_open_count(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(DISTINCT ir.ir_id)
        FROM internal_requests ir
        INNER JOIN internal_request_departments ird
            ON ird.ir_id = ir.ir_id
        WHERE ir.hotel_id = ?
          AND ir.created_by = ?
          AND ir.status <> 'CANCELED'
          AND ird.status IN ('NEW', 'PENDING')
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
}

function count_created_requests_open_departments_count(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM internal_request_departments ird
        INNER JOIN internal_requests ir
            ON ir.ir_id = ird.ir_id
        WHERE ir.hotel_id = ?
          AND ir.created_by = ?
          AND ir.status <> 'CANCELED'
          AND ird.status IN ('NEW', 'PENDING')
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
}

function count_created_requests_done_departments_count(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM internal_request_departments ird
        INNER JOIN internal_requests ir
            ON ir.ir_id = ird.ir_id
        WHERE ir.hotel_id = ?
          AND ir.created_by = ?
          AND ir.status <> 'CANCELED'
          AND ird.status = 'DONE'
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

    $user_dep_ids = fetch_user_department_ids($pdo, $hotel_id, $user_id);

    json_ok([
        'department_open_requests_count' => count_department_open_rows($pdo, $hotel_id, $user_dep_ids),
        'created_requests_open_count' => count_created_requests_open_count($pdo, $hotel_id, $user_id),
        'created_requests_open_departments_count' => count_created_requests_open_departments_count($pdo, $hotel_id, $user_id),
        'created_requests_done_departments_count' => count_created_requests_done_departments_count($pdo, $hotel_id, $user_id),
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}