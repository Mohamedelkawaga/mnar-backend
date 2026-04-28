<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

ini_set('display_errors', '0');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        json_fail('Method not allowed');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        http_response_code(400);
        json_fail('Invalid JSON data');
    }

    $executor_user_id = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    if ($executor_user_id <= 0 || $hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    $limit = isset($data['limit']) ? (int)$data['limit'] : 50;
    $offset = isset($data['offset']) ? (int)$data['offset'] : 0;

    if ($limit <= 0) $limit = 50;
    if ($limit > 100) $limit = 100;
    if ($offset < 0) $offset = 0;

    $stmt = $pdo->prepare("SELECT role, is_active FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$executor_user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) {
        http_response_code(401);
        json_fail('User not found');
    }

    if ((int)($executor['is_active'] ?? 0) !== 1) {
        http_response_code(403);
        json_fail('Account is inactive');
    }

    if (($executor['role'] ?? '') !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN can view deactivated users');
    }

    $sql = "
        SELECT
            u.user_id,
            u.full_name,
            u.username,
            u.role,
            p.position_name,
            u.is_active,
            u.created_at,
            u.created_by,
            u.updated_at,
            u.updated_by,
            u.password_changed_at
        FROM users u
        INNER JOIN (
            SELECT ut.user_id, ut.hotel_id, ut.position_id, ut.event_state
            FROM users_transportations ut
            INNER JOIN (
                SELECT user_id, MAX(user_trns_id) AS last_trns_id
                FROM users_transportations
                WHERE hotel_id = :hotel_id_lut
                GROUP BY user_id
            ) t ON t.user_id = ut.user_id AND t.last_trns_id = ut.user_trns_id
        ) lut ON lut.user_id = u.user_id AND lut.hotel_id = :hotel_id
        LEFT JOIN positions p ON p.position_id = lut.position_id
        WHERE
            u.is_active = 0
            AND lut.event_state = 'DEACTIVATED'
            AND u.role != 'HOTEL_ADMIN'
        ORDER BY
            CASE
                WHEN u.role = 'GM' THEN 1
                WHEN u.role = 'MANAGER' THEN 2
                WHEN u.role = 'STAFF' THEN 3
                ELSE 4
            END,
            u.user_id
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':hotel_id_lut', $hotel_id, PDO::PARAM_INT);
    $stmt->bindValue(':hotel_id', $hotel_id, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $has_more = false;
    if (count($users) > $limit) {
        $has_more = true;
        $users = array_slice($users, 0, $limit);
    }

    if (empty($users)) {
        json_ok([
            'items' => [],
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => false
        ], 'No deactivated users found in this hotel');
    }

    $user_ids = array_map(static fn($u) => (int)$u['user_id'], $users);
    $placeholders = implode(',', array_fill(0, count($user_ids), '?'));

    $dept_map = [];
    if (!empty($user_ids)) {
        $sql_deps = "
            SELECT
                ud.user_id,
                ud.dep_id,
                ud.is_primary,
                d.dep_name
            FROM users_departments ud
            LEFT JOIN departments d
                ON d.dep_id = ud.dep_id
            WHERE ud.hotel_id = ?
              AND ud.user_id IN ($placeholders)
            ORDER BY ud.user_id, ud.dep_id
        ";

        $params = array_merge([$hotel_id], $user_ids);
        $stmt2 = $pdo->prepare($sql_deps);
        $stmt2->execute($params);
        $deps = $stmt2->fetchAll(PDO::FETCH_ASSOC);

        foreach ($deps as $row) {
            $uid = (int)$row['user_id'];
            if (!isset($dept_map[$uid])) $dept_map[$uid] = [];
            $dept_map[$uid][] = [
                'dep_id' => (int)$row['dep_id'],
                'dep_name' => $row['dep_name'] ?? null,
                'is_primary' => (int)$row['is_primary'],
            ];
        }
    }

    $items = [];
    foreach ($users as $u) {
        $uid = (int)$u['user_id'];
        $u['departments'] = $dept_map[$uid] ?? [];
        $items[] = $u;
    }

    json_ok([
        'items' => $items,
        'limit' => $limit,
        'offset' => $offset,
        'has_more' => $has_more
    ], 'Deactivated users retrieved successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}