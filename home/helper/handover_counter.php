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

function read_json_body(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        $cached = [];
        return $cached;
    }

    $json = json_decode($raw, true);
    $cached = is_array($json) ? $json : [];
    return $cached;
}

function input_param(string $key)
{
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }
    if (array_key_exists($key, $_POST)) {
        return $_POST[$key];
    }

    $json = read_json_body();
    return $json[$key] ?? null;
}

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

function is_hotel_admin_role(string $role): bool
{
    $role = normalize_role($role);
    return $role === 'HOTEL_ADMIN';
}

function build_placeholders(int $count): string
{
    if ($count <= 0) {
        throw new InvalidArgumentException('Invalid placeholders count');
    }

    return implode(',', array_fill(0, $count, '?'));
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
    $ids = array_values(array_unique(array_map('intval', $rows)));

    return array_values(array_filter($ids, static fn($id) => $id > 1));
}

function build_department_scope_sql(int $selected_dep_id, string $role, array $allowed_dep_ids): array
{
    if ($selected_dep_id <= 0) {
        json_fail('dep_id is required', 400);
    }

    if ($selected_dep_id === 1) {
        if (is_gm_role($role)) {
            return [
                'sql' => '',
                'params' => [],
            ];
        }

        if (empty($allowed_dep_ids)) {
            return [
                'sql' => ' AND 1 = 0 ',
                'params' => [],
            ];
        }

        $ph = build_placeholders(count($allowed_dep_ids));

        return [
            'sql' => " AND ht.dep_id IN ($ph) ",
            'params' => $allowed_dep_ids,
        ];
    }

    if (!is_gm_role($role) && !in_array($selected_dep_id, $allowed_dep_ids, true)) {
        json_fail('Unauthorized department', 403);
    }

    return [
        'sql' => ' AND ht.dep_id = ? ',
        'params' => [$selected_dep_id],
    ];
}

function fetch_count(PDO $pdo, string $sql, array $params): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function count_department_open(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.status = 'OPEN'
    ";

    $params = array_merge([$hotel_id], $scope_params);
    return fetch_count($pdo, $sql, $params);
}

function count_department_late(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.status = 'OPEN'
          AND ht.notify_at < NOW()
    ";

    $params = array_merge([$hotel_id], $scope_params);
    return fetch_count($pdo, $sql, $params);
}

function count_department_done_today(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.status = 'DONE'
          AND DATE(ht.done_at) = CURDATE()
    ";

    $params = array_merge([$hotel_id], $scope_params);
    return fetch_count($pdo, $sql, $params);
}

function count_created_by_me_open(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    int $user_id
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.created_by = ?
          AND ht.status = 'OPEN'
    ";

    $params = array_merge([$hotel_id], $scope_params, [$user_id]);
    return fetch_count($pdo, $sql, $params);
}

function count_done_by_me_today(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    int $user_id
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.done_by = ?
          AND ht.status = 'DONE'
          AND DATE(ht.done_at) = CURDATE()
    ";

    $params = array_merge([$hotel_id], $scope_params, [$user_id]);
    return fetch_count($pdo, $sql, $params);
}

function count_my_assignments_open(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    int $user_id
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.status = 'OPEN'
          AND EXISTS (
                SELECT 1
                FROM assignments ta
                WHERE ta.hotel_id = ?
                  AND ta.entity_type = 'HANDOVER'
                  AND ta.entity_id = ht.task_id
                  AND ta.assigned_to = ?
                  AND ta.completed_at IS NULL
          )
    ";

    $params = array_merge([$hotel_id], $scope_params, [$hotel_id, $user_id]);
    return fetch_count($pdo, $sql, $params);
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $dep_raw = input_param('dep_id');
    $dep_str = strv($dep_raw);
    if ($dep_str === '' || !ctype_digit($dep_str)) {
        json_fail('dep_id is required', 400);
    }
    $selected_dep_id = (int)$dep_str;

    $role = fetch_user_role($pdo, $user_id);
    if ($role === '') {
        json_fail('Unauthorized', 401);
    }

    if (is_hotel_admin_role($role)) {
        json_fail('Unauthorized', 403);
    }

    $allowed_dep_ids = fetch_user_department_ids($pdo, $hotel_id, $user_id);

    $scope = build_department_scope_sql($selected_dep_id, $role, $allowed_dep_ids);
    $scope_sql = $scope['sql'];
    $scope_params = $scope['params'];

    json_ok([
        'to_my_department' => [
            'open' => count_department_open($pdo, $hotel_id, $scope_sql, $scope_params),
            'late' => count_department_late($pdo, $hotel_id, $scope_sql, $scope_params),
            'done_today' => count_department_done_today($pdo, $hotel_id, $scope_sql, $scope_params),
        ],
        'created_by_me' => count_created_by_me_open($pdo, $hotel_id, $scope_sql, $scope_params, $user_id),
        'done_by_me_today' => count_done_by_me_today($pdo, $hotel_id, $scope_sql, $scope_params, $user_id),
        'my_assignments' => count_my_assignments_open($pdo, $hotel_id, $scope_sql, $scope_params, $user_id),
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}