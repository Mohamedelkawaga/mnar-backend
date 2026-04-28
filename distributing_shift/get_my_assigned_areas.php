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

    // 1) Only areas where current user still has an OPEN assignment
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
        ORDER BY ra.sort_order ASC, ra.area_name ASC
    ");
    $stmt->execute([$auth_hotel_id, $auth_user_id, $dep_id]);
    $areas_raw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (empty($areas_raw)) {
        json_ok(['areas' => []], 'OK');
    }

    $area_ids = array_map(static fn($a) => (int)$a['area_id'], $areas_raw);
    $in = implode(',', array_fill(0, count($area_ids), '?'));

    // 2) Open assignments only for those open areas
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
          AND a.entity_id IN ($in)
        ORDER BY a.entity_id ASC, ud.position_id ASC, u.full_name ASC
    ");
    $stmt->execute(array_merge([$dep_id, $auth_hotel_id], $area_ids));
    $assign_rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $assign_map = [];
    foreach ($assign_rows as $r) {
        $aid = (int)$r['area_id'];
        if (!isset($assign_map[$aid])) {
            $assign_map[$aid] = [];
        }

        $label = _s($r['full_name'] ?? '');
        $pos   = _s($r['position_name'] ?? '');
        if ($label !== '' && $pos !== '') {
            $label .= ' - ' . $pos;
        }

        $assign_map[$aid][] = [
            'assignment_id' => (int)$r['assignment_id'],
            'user_id'       => (int)$r['user_id'],
            'label'         => $label,
            'assigned_at'   => $r['assigned_at'] ?? null,
        ];
    }

    // 3) Counts
    $stmt = $pdo->prepare("
        SELECT entity_id AS area_id, COUNT(*) AS cnt
        FROM comments
        WHERE hotel_id = ?
          AND entity_type = ?
          AND is_deleted = 0
          AND entity_id IN ($in)
        GROUP BY entity_id
    ");
    $stmt->execute(array_merge([$auth_hotel_id, $ENTITY_TYPE], $area_ids));
    $comments_map = [];
    foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
        $comments_map[(int)$r['area_id']] = (int)$r['cnt'];
    }

    $stmt = $pdo->prepare("
        SELECT entity_id AS area_id, COUNT(*) AS cnt
        FROM attachments
        WHERE entity_type = ?
          AND is_deleted = 0
          AND entity_id IN ($in)
        GROUP BY entity_id
    ");
    $stmt->execute(array_merge([$ENTITY_TYPE], $area_ids));
    $attachments_map = [];
    foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
        $attachments_map[(int)$r['area_id']] = (int)$r['cnt'];
    }

    $stmt = $pdo->prepare("
        SELECT entity_id AS area_id, COUNT(*) AS cnt
        FROM acknowledgements
        WHERE entity_type = ?
          AND entity_id IN ($in)
        GROUP BY entity_id
    ");
    $stmt->execute(array_merge([$ENTITY_TYPE], $area_ids));
    $ack_map = [];
    foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
        $ack_map[(int)$r['area_id']] = (int)$r['cnt'];
    }

    // 4) is_acked for current user
    $stmt = $pdo->prepare("
        SELECT entity_id AS area_id
        FROM acknowledgements
        WHERE entity_type = ?
          AND user_id = ?
          AND entity_id IN ($in)
    ");
    $stmt->execute(array_merge([$ENTITY_TYPE, $auth_user_id], $area_ids));
    $acked_set = [];
    foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
        $acked_set[(int)$r['area_id']] = true;
    }

    // 5) Build response
    $areas = [];
    foreach ($areas_raw as $a) {
        $aid = (int)$a['area_id'];
        $assignments = $assign_map[$aid] ?? [];

        $areas[] = [
            'area_id'           => $aid,
            'area_name'         => _s($a['area_name'] ?? ''),
            'sort_order'        => (int)($a['sort_order'] ?? 0),
            'assignments'       => $assignments,
            'assignments_count' => count($assignments),
            'comments_count'    => (int)($comments_map[$aid] ?? 0),
            'ack_count'         => (int)($ack_map[$aid] ?? 0),
            'attachments_count' => (int)($attachments_map[$aid] ?? 0),
            'is_acked'          => isset($acked_set[$aid]) ? 1 : 0,
        ];
    }

    json_ok(['areas' => $areas], 'OK');

} catch (Throwable $e) {
    json_fail('Server error', ['error' => $e->getMessage()]);
}