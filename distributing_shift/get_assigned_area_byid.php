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

    $input = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $dep_id  = (int)($input['dep_id'] ?? 0);
    $area_id = (int)($input['area_id'] ?? 0);

    if ($dep_id <= 0) {
        json_fail('Missing dep_id', 400);
    }

    if ($area_id <= 0) {
        json_fail('Missing area_id', 400);
    }

    $ENTITY_TYPE = 'DISTRIBUTING_SHIFT';

    // 1) Only this area if current user still has an OPEN assignment on it
    $stmt = $pdo->prepare("
        SELECT DISTINCT
            ra.area_id,
            ra.area_name,
            ra.sort_order
        FROM assignments a
        INNER JOIN room_areas ra
            ON ra.area_id = a.entity_id
           AND ra.hotel_id = a.hotel_id
        WHERE a.hotel_id = ?
          AND a.entity_type = 'DISTRIBUTING_SHIFT'
          AND a.completed_at IS NULL
          AND a.assigned_to = ?
          AND ra.dep_id = ?
          AND ra.is_active = 1
          AND ra.area_id = ?
        LIMIT 1
    ");
    $stmt->execute([$auth_hotel_id, $auth_user_id, $dep_id, $area_id]);
    $area = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$area) {
        json_ok(['item' => null], 'OK');
    }

    // 2) Open assignments only for this open area
    $stmt = $pdo->prepare("
        SELECT
            a.id AS assignment_id,
            a.entity_id AS area_id,
            a.assigned_to AS user_id,
            a.assigned_at,
            u.full_name,
            p.position_name
        FROM assignments a
        INNER JOIN users u
            ON u.user_id = a.assigned_to
           AND u.hotel_id = a.hotel_id
           AND u.is_active = 1
        LEFT JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = u.hotel_id
           AND ud.dep_id = ?
        LEFT JOIN positions p
            ON p.position_id = ud.position_id
        WHERE a.hotel_id = ?
          AND a.entity_type = 'DISTRIBUTING_SHIFT'
          AND a.completed_at IS NULL
          AND a.entity_id = ?
        ORDER BY a.entity_id ASC, ud.position_id ASC, u.full_name ASC
    ");
    $stmt->execute([$dep_id, $auth_hotel_id, $area_id]);
    $assign_rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $assignments = [];
    foreach ($assign_rows as $r) {
        $label = _s($r['full_name'] ?? '');
        $pos   = _s($r['position_name'] ?? '');
        if ($label !== '' && $pos !== '') {
            $label .= ' - ' . $pos;
        }

        $assignments[] = [
            'assignment_id' => (int)$r['assignment_id'],
            'user_id'       => (int)$r['user_id'],
            'label'         => $label,
            'assigned_at'   => $r['assigned_at'] ?? null,
        ];
    }

    // 3) Counts
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS cnt
        FROM comments
        WHERE hotel_id = ?
          AND entity_type = ?
          AND is_deleted = 0
          AND entity_id = ?
    ");
    $stmt->execute([$auth_hotel_id, $ENTITY_TYPE, $area_id]);
    $comments_count = (int)($stmt->fetchColumn() ?: 0);

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS cnt
        FROM attachments
        WHERE entity_type = ?
          AND is_deleted = 0
          AND entity_id = ?
    ");
    $stmt->execute([$ENTITY_TYPE, $area_id]);
    $attachments_count = (int)($stmt->fetchColumn() ?: 0);

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS cnt
        FROM acknowledgements
        WHERE entity_type = ?
          AND entity_id = ?
    ");
    $stmt->execute([$ENTITY_TYPE, $area_id]);
    $ack_count = (int)($stmt->fetchColumn() ?: 0);

    // 4) is_acked for current user
    $stmt = $pdo->prepare("
        SELECT 1
        FROM acknowledgements
        WHERE entity_type = ?
          AND user_id = ?
          AND entity_id = ?
        LIMIT 1
    ");
    $stmt->execute([$ENTITY_TYPE, $auth_user_id, $area_id]);
    $is_acked = $stmt->fetchColumn() ? 1 : 0;

    // 5) Build response
    $item = [
        'area_id'           => (int)$area['area_id'],
        'area_name'         => _s($area['area_name'] ?? ''),
        'sort_order'        => (int)($area['sort_order'] ?? 0),
        'assignments'       => $assignments,
        'assignments_count' => count($assignments),
        'comments_count'    => $comments_count,
        'ack_count'         => $ack_count,
        'attachments_count' => $attachments_count,
        'is_acked'          => $is_acked,
    ];

    json_ok(['item' => $item], 'OK');

} catch (Throwable $e) {
    json_fail('Server error', ['error' => $e->getMessage()]);
}