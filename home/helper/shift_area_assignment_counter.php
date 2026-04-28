<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function _s($v): string {
    return trim((string)($v ?? ''));
}

try {
    $auth_user_id  = (int)($auth_user['user_id'] ?? 0);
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
        json_fail('Missing dep_id', 400);
    }

    $ENTITY_TYPE = 'DISTRIBUTING_SHIFT';

    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT ra.area_id)
        FROM assignments a
        INNER JOIN room_areas ra
            ON ra.area_id = a.entity_id
           AND ra.hotel_id = a.hotel_id
        WHERE a.hotel_id = ?
          AND a.entity_type = ?
          AND a.completed_at IS NULL
          AND a.assigned_to = ?
          AND ra.dep_id = ?
          AND ra.is_active = 1
          AND NOT EXISTS (
                SELECT 1
                FROM acknowledgements ack
                WHERE ack.entity_type = ?
                  AND ack.entity_id = ra.area_id
                  AND ack.user_id = ?
          )
    ");
    $stmt->execute([
        $auth_hotel_id,
        $ENTITY_TYPE,
        $auth_user_id,
        $dep_id,
        $ENTITY_TYPE,
        $auth_user_id,
    ]);

    $new_assigned_areas_count = (int)$stmt->fetchColumn();

    json_ok([
        'new_assigned_areas_count' => $new_assigned_areas_count,
    ], 'OK');

} catch (Throwable $e) {
    json_fail('Server error', 500);
}