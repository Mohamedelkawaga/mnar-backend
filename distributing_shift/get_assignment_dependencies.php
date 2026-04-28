<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

try {

    $auth_user_id = (int)($auth_user['user_id'] ?? 0);
    $auth_hotel_id = (int)(
        $auth_user['hotel_id']
        ?? $auth_user['hotel']['hotel_id']
        ?? 0
    );

    if ($auth_user_id <= 0 || $auth_hotel_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $input  = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $dep_id = (int)($input['dep_id'] ?? 0);

    if ($dep_id <= 0) {
        json_fail('dep_id required', 400);
    }

    $stmt = $pdo->prepare("
        SELECT
            u.user_id,
            ud.position_id,
            u.full_name,
            p.position_name
        FROM users u
        INNER JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = u.hotel_id
        LEFT JOIN positions p
            ON p.position_id = ud.position_id
        WHERE u.hotel_id = ?
          AND ud.dep_id = ?
          AND u.is_active = 1
        ORDER BY ud.position_id ASC, u.full_name ASC
    ");
    $stmt->execute([$auth_hotel_id, $dep_id]);

    $users = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

        $label = (string)$row['full_name'];
        if (!empty($row['position_name'])) {
            $label .= ' - ' . $row['position_name'];
        }

        $users[] = [
            'user_id'     => (int)$row['user_id'],
            'position_id' => (int)$row['position_id'],
            'label'       => $label,
        ];
    }

    json_ok([
        'users' => $users
    ]);

} catch (Throwable $e) {

    json_fail('Server error', [
        'error' => $e->getMessage()
    ]);
}
