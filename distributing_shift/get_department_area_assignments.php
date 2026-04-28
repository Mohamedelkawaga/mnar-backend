<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

try {
    $auth_user_id  = (int)($auth_user['user_id'] ?? 0);
    $auth_hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($auth_hotel_id <= 0 || $auth_user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $input = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $role   = strtoupper(trim((string)($input['role'] ?? '')));
    $dep_id = (int)($input['dep_id'] ?? 0);

    if (!in_array($role, ['MANAGER', 'GM'], true)) {
        json_fail('Unauthorized role', 403);
    }
    if ($dep_id <= 0) {
        json_fail('Invalid dep_id', 400);
    }

    $stmt = $pdo->prepare("
        SELECT user_id, hotel_id, role, is_active
        FROM users
        WHERE user_id = ?
          AND hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$auth_user_id, $auth_hotel_id]);
    $me = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$me || (int)($me['is_active'] ?? 0) !== 1) {
        json_fail('User not active', 403);
    }

    if (strtoupper((string)($me['role'] ?? '')) !== $role) {
        json_fail('Role mismatch', 403);
    }

    $stmt = $pdo->prepare("
        SELECT 1
        FROM users_departments
        WHERE user_id = ?
          AND hotel_id = ?
          AND dep_id = ?
        LIMIT 1
    ");
    $stmt->execute([$auth_user_id, $auth_hotel_id, $dep_id]);
    if (!$stmt->fetch()) {
        json_fail('Manager not assigned to this department', 403);
    }

    $stmt = $pdo->prepare("
        SELECT
            a.id          AS assignment_id,
            a.entity_id   AS area_id,
            ra.area_name,
            ra.sort_order,

            a.assigned_to AS user_id,
            u.full_name,

            ud.position_id,
            p.position_name,

            a.assigned_by,
            a.assigned_at
        FROM assignments a
        INNER JOIN room_areas ra
            ON ra.area_id = a.entity_id
           AND ra.hotel_id = a.hotel_id
           AND ra.dep_id = ?
        INNER JOIN users u
            ON u.user_id = a.assigned_to
           AND u.hotel_id = a.hotel_id
        INNER JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = u.hotel_id
           AND ud.dep_id = ?
        LEFT JOIN positions p
            ON p.position_id = ud.position_id
        WHERE a.hotel_id = ?
          AND a.entity_type = 'DISTRIBUTING_SHIFT'
          AND a.completed_at IS NULL
          AND u.is_active = 1
          AND ra.is_active = 1
        ORDER BY ra.sort_order ASC, ud.position_id ASC, u.full_name ASC
    ");
    $stmt->execute([$dep_id, $dep_id, $auth_hotel_id]);

    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $label = (string)($row['full_name'] ?? '');
        if (!empty($row['position_name'])) {
            $label .= ' - ' . $row['position_name'];
        }

        $items[] = [
            'assignment_id' => (int)$row['assignment_id'],
            'area_id'       => (int)$row['area_id'],
            'area_name'     => (string)$row['area_name'],
            'sort_order'    => (int)$row['sort_order'],
            'user_id'       => (int)$row['user_id'],
            'position_id'   => isset($row['position_id']) ? (int)$row['position_id'] : null,
            'user_label'    => $label,
            'assigned_by'   => isset($row['assigned_by']) ? (int)$row['assigned_by'] : null,
            'assigned_at'   => $row['assigned_at'],
        ];
    }

    json_ok([
        'assignments' => $items
    ], 'OK');

} catch (Throwable $e) {
    json_fail('Server error', [
        'error' => $e->getMessage()
    ]);
}