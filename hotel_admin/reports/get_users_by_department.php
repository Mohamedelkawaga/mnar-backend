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

    $dep_id = (int)($data['dep_id'] ?? 0);
    if ($dep_id <= 0) {
        http_response_code(400);
        json_fail('Department ID is required');
    }

    // Pagination
    $limit = isset($data['limit']) ? (int)$data['limit'] : 50;
    $offset = isset($data['offset']) ? (int)$data['offset'] : 0;

    if ($limit <= 0) $limit = 50;
    if ($limit > 100) $limit = 100; // safety cap
    if ($offset < 0) $offset = 0;

    // Permissions: HOTEL_ADMIN only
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
        json_fail('Only HOTEL_ADMIN can view department users');
    }

    // Fetch users in the selected department for THIS hotel (limit + 1 => has_more)
    $sql = "
        SELECT
            u.user_id,
            u.full_name,
            u.username,
            u.role,
            u.is_active,
            u.created_at,
            u.created_by,
            u.updated_at,
            u.updated_by,
            u.password_changed_at,
            ud.dep_id,
            ud.is_primary,
            d.dep_name,
            p.position_name
        FROM users u
        INNER JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = u.hotel_id
        LEFT JOIN departments d
            ON d.dep_id = ud.dep_id
        LEFT JOIN (
            SELECT ut.user_id, ut.hotel_id, ut.position_id
            FROM users_transportations ut
            INNER JOIN (
                SELECT user_id, MAX(user_trns_id) AS last_trns_id
                FROM users_transportations
                WHERE hotel_id = :hotel_id_lut
                GROUP BY user_id
            ) t ON t.user_id = ut.user_id AND t.last_trns_id = ut.user_trns_id
        ) lut ON lut.user_id = u.user_id AND lut.hotel_id = u.hotel_id
        LEFT JOIN positions p ON p.position_id = lut.position_id
        WHERE
            u.hotel_id = :hotel_id
            AND u.is_active = 1
            AND u.role != 'HOTEL_ADMIN'
            AND ud.dep_id = :dep_id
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
    $stmt->bindValue(':dep_id', $dep_id, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $has_more = false;
    if (count($rows) > $limit) {
        $has_more = true;
        $rows = array_slice($rows, 0, $limit);
    }

    if (empty($rows)) {
        json_ok([
            'items' => [],
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => false
        ], 'No active users found in this department');
    }

    // Normalize response
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'user_id' => (int)$r['user_id'],
            'full_name' => (string)$r['full_name'],
            'username' => (string)$r['username'],
            'role' => (string)$r['role'],
            'position_name' => $r['position_name'] ?? null,
            'is_active' => (int)$r['is_active'],
            'created_at' => $r['created_at'] ?? null,
            'created_by' => $r['created_by'] ?? null,
            'updated_at' => $r['updated_at'] ?? null,
            'updated_by' => $r['updated_by'] ?? null,
            'password_changed_at' => $r['password_changed_at'] ?? null,
            'department_info' => [
                'dep_id' => (int)$r['dep_id'],
                'dep_name' => $r['dep_name'] ?? null,
                'is_primary' => (int)$r['is_primary'],
            ],
        ];
    }

    json_ok([
        'items' => $items,
        'limit' => $limit,
        'offset' => $offset,
        'has_more' => $has_more
    ], 'Department users retrieved successfully');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}