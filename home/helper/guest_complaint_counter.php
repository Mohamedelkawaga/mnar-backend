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
        ORDER BY dep_id ASC
    ");
    $stmt->execute([$hotel_id, $user_id]);

    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $rows = array_values(array_unique(array_map('intval', $rows)));

    return array_values(array_filter($rows, static fn($id) => $id > 0));
}

function user_belongs_to_department(array $dep_ids, int $dep_id): bool
{
    return in_array($dep_id, $dep_ids, true);
}

function fetch_count(PDO $pdo, string $sql, array $params): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function count_complaints_today(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND DATE(gc.created_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function count_open_unreviewed_complaints(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND gc.state = 'open'
          AND gc.reviewer IS NULL
          AND gc.reviewed_at IS NULL
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function count_in_progress_complaints_all(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND gc.state = 'open'
          AND gc.reviewer IS NOT NULL
          AND gc.reviewed_at IS NOT NULL
          AND gc.finish_by IS NULL
          AND gc.finish_at IS NULL
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function count_in_progress_complaints_by_departments(PDO $pdo, int $hotel_id, array $dep_ids): int
{
    if (empty($dep_ids)) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($dep_ids), '?'));

    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND gc.state = 'open'
          AND gc.reviewer IS NOT NULL
          AND gc.reviewed_at IS NOT NULL
          AND gc.finish_by IS NULL
          AND gc.finish_at IS NULL
          AND gc.dep_id IN ($placeholders)
    ";

    $params = array_merge([$hotel_id], $dep_ids);
    return fetch_count($pdo, $sql, $params);
}

function count_closed_today_complaints(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND gc.state = 'finish'
          AND gc.reviewer IS NOT NULL
          AND gc.reviewed_at IS NOT NULL
          AND gc.finish_by IS NOT NULL
          AND gc.finish_at IS NOT NULL
          AND DATE(gc.finish_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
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

    $can_view_all = false;

    if (is_gm_role($role) || is_manager_role($role) || user_belongs_to_department($user_dep_ids, 14)) {
        $can_view_all = true;
    }

    $complaints_today = count_complaints_today($pdo, $hotel_id);
    $open_unreviewed_complaints = count_open_unreviewed_complaints($pdo, $hotel_id);
    $closed_today_complaints = count_closed_today_complaints($pdo, $hotel_id);

    if ($can_view_all) {
        $in_progress_complaints = count_in_progress_complaints_all($pdo, $hotel_id);
    } else {
        $in_progress_complaints = count_in_progress_complaints_by_departments($pdo, $hotel_id, $user_dep_ids);
    }

    json_ok([
        'complaints_today' => $complaints_today,
        'open_unreviewed_complaints' => $open_unreviewed_complaints,
        'in_progress_complaints' => $in_progress_complaints,
        'closed_today_complaints' => $closed_today_complaints,
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}