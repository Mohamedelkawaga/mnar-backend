<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

try {

    $hotel_id = (int)(
        $auth_user['hotel_id']
        ?? $auth_user['hotel']['hotel_id']
        ?? 0
    );
    $auth_user_id = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $auth_user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data  = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $dep_id = (int)($data['dep_id'] ?? 0);
    $role_body = strtoupper(strv($data['role'] ?? ''));

    if ($dep_id <= 0) {
        json_fail('Invalid dep_id', 400);
    }

    // ✅ Confirm user from DB (role + is_active) - do not trust body
    $stmt = $pdo->prepare("
        SELECT role, is_active
        FROM users
        WHERE user_id = :uid AND hotel_id = :hid
        LIMIT 1
    ");
    $stmt->execute([':uid' => $auth_user_id, ':hid' => $hotel_id]);
    $me = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$me || (int)($me['is_active'] ?? 0) !== 1) {
        json_fail('User not active', 403);
    }

    $role_db = strtoupper(strv($me['role'] ?? ''));
    if (!in_array($role_db, ['MANAGER', 'GM'], true)) {
        json_fail('Forbidden', 403);
    }

    // ✅ Manager must belong to this department
    $stmt = $pdo->prepare("
        SELECT 1
        FROM users_departments
        WHERE user_id = :uid
          AND hotel_id = :hid
          AND dep_id = :dep
        LIMIT 1
    ");
    $stmt->execute([':uid' => $auth_user_id, ':hid' => $hotel_id, ':dep' => $dep_id]);
    if (!$stmt->fetch()) {
        json_fail('Not assigned to this department', 403);
    }

    // ✅ 1) Areas of this department only
    $stmt = $pdo->prepare("
        SELECT area_id, area_name, sort_order
        FROM room_areas
        WHERE hotel_id = :hid
          AND dep_id = :dep
          AND is_active = 1
        ORDER BY sort_order ASC, area_name ASC
    ");
    $stmt->execute([':hid' => $hotel_id, ':dep' => $dep_id]);
    $areas_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$areas_raw) {
        json_ok(['areas' => []]);
    }

    $area_ids = [];
    foreach ($areas_raw as $a) {
        $area_ids[] = (int)$a['area_id'];
    }

    $in = implode(',', array_fill(0, count($area_ids), '?'));

    // ✅ 2) Assignments list from task_assignments (unified table)
    // Active assignment = completed_at IS NULL
    $stmt = $pdo->prepare("
        SELECT
            ta.id AS assignment_id,
            ta.entity_id AS area_id,
            ta.assigned_to AS user_id,
            ta.assigned_at,

            u.full_name,
            p.position_name
        FROM assignments ta
        INNER JOIN users u
            ON u.user_id = ta.assigned_to
           AND u.hotel_id = ta.hotel_id
           AND u.is_active = 1
        LEFT JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = u.hotel_id
           AND ud.dep_id = ?
        LEFT JOIN positions p
            ON p.position_id = ud.position_id
           AND (p.is_active = 1 OR p.is_active IS NULL)
        WHERE ta.hotel_id = ?
          AND ta.entity_type = 'DISTRIBUTING_SHIFT'
          AND ta.completed_at IS NULL
          AND ta.entity_id IN ($in)
        ORDER BY ta.entity_id ASC, ud.position_id ASC, u.full_name ASC
    ");
    $stmt->execute(array_merge([$dep_id, $hotel_id], $area_ids));

    $assignments_map = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

        $label = strv($row['full_name'] ?? '');
        $pos = strv($row['position_name'] ?? '');
        if ($label !== '' && $pos !== '') $label .= ' - ' . $pos;

        $aid = (int)$row['area_id'];
        $assignments_map[$aid][] = [
            'assignment_id' => (int)$row['assignment_id'],
            'user_id'       => (int)$row['user_id'],
            'label'         => $label,
            'assigned_at'   => $row['assigned_at'] ?? null,
        ];
    }

    // ✅ assignments_count
    $assignments_count_map = [];
    foreach ($area_ids as $aid) {
        $assignments_count_map[$aid] = isset($assignments_map[$aid]) ? count($assignments_map[$aid]) : 0;
    }

    // ✅ entity_type candidates
    $entity_types = [
        'DISTRIBUTING_SHIFT'
    ];
    $types_in = implode(',', array_fill(0, count($entity_types), '?'));

    // ✅ 3) comments_count
    $stmt = $pdo->prepare("
        SELECT c.entity_id AS area_id, COUNT(*) AS ccount
        FROM comments c
        INNER JOIN room_areas ra
            ON ra.area_id = c.entity_id
           AND ra.hotel_id = ?
        WHERE c.entity_type IN ($types_in)
          AND c.entity_id IN ($in)
          AND c.is_deleted = 0
          AND c.hotel_id = ?
        GROUP BY c.entity_id
    ");
    $stmt->execute(array_merge([$hotel_id], $entity_types, $area_ids, [$hotel_id]));

    $comments_count_map = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $comments_count_map[(int)$r['area_id']] = (int)$r['ccount'];
    }

    // ✅ 4) ack_count
    $stmt = $pdo->prepare("
        SELECT a.entity_id AS area_id, COUNT(*) AS acount
        FROM acknowledgements a
        INNER JOIN room_areas ra
            ON ra.area_id = a.entity_id
           AND ra.hotel_id = ?
        WHERE a.entity_type IN ($types_in)
          AND a.entity_id IN ($in)
        GROUP BY a.entity_id
    ");
    $stmt->execute(array_merge([$hotel_id], $entity_types, $area_ids));

    $ack_count_map = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $ack_count_map[(int)$r['area_id']] = (int)$r['acount'];
    }

    // ✅ 5) attachments_count
    $stmt = $pdo->prepare("
        SELECT at.entity_id AS area_id, COUNT(*) AS tcount
        FROM attachments at
        INNER JOIN room_areas ra
            ON ra.area_id = at.entity_id
           AND ra.hotel_id = ?
        WHERE at.entity_type IN ($types_in)
          AND at.entity_id IN ($in)
          AND at.is_deleted = 0
        GROUP BY at.entity_id
    ");
    $stmt->execute(array_merge([$hotel_id], $entity_types, $area_ids));

    $attachments_count_map = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $attachments_count_map[(int)$r['area_id']] = (int)$r['tcount'];
    }

    // ✅ Build response areas
    $areas = [];
    foreach ($areas_raw as $a) {

        $aid = (int)$a['area_id'];

        $areas[] = [
            'area_id'            => $aid,
            'area_name'          => strv($a['area_name'] ?? ''),
            'sort_order'         => (int)($a['sort_order'] ?? 0),

            'assignments'        => $assignments_map[$aid] ?? [],
            'assignments_count'  => $assignments_count_map[$aid] ?? 0,

            'comments_count'     => $comments_count_map[$aid] ?? 0,
            'ack_count'          => $ack_count_map[$aid] ?? 0,
            'attachments_count'  => $attachments_count_map[$aid] ?? 0,
        ];
    }

    json_ok([
        'areas' => $areas
    ]);

} catch (Throwable $e) {
    json_fail('Server error', [
        'error' => $e->getMessage()
    ]);
}
