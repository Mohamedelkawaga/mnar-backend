<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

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
    $lang = strtolower(strv($data['lang'] ?? 'en'));
    if ($lang !== 'ar' && $lang !== 'en') {
        $lang = 'en';
    }

    if ($dep_id <= 0) {
        json_fail('Invalid dep_id', 400);
    }

    // Confirm user
    $stmt = $pdo->prepare("
        SELECT role, is_active, full_name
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

    // Must belong to department
    $stmt = $pdo->prepare("
        SELECT d.dep_name
        FROM users_departments ud
        LEFT JOIN departments d
          ON d.dep_id = ud.dep_id
        WHERE ud.user_id = :uid
          AND ud.hotel_id = :hid
          AND ud.dep_id = :dep
        LIMIT 1
    ");
    $stmt->execute([
        ':uid' => $auth_user_id,
        ':hid' => $hotel_id,
        ':dep' => $dep_id
    ]);
    $myDep = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$myDep) {
        json_fail('Not assigned to this department', 403);
    }

    // Hotel name
    $stmt = $pdo->prepare("
        SELECT hotel_name
        FROM hotels
        WHERE hotel_id = ?
        LIMIT 1
    ");
    $stmt->execute([$hotel_id]);
    $hotel = $stmt->fetch(PDO::FETCH_ASSOC);
    $hotel_name = strv($hotel['hotel_name'] ?? '');

    // Areas of this department
    $stmt = $pdo->prepare("
        SELECT area_id, area_name, sort_order
        FROM room_areas
        WHERE hotel_id = :hid
          AND dep_id = :dep
          AND is_active = 1
        ORDER BY sort_order ASC, area_name ASC
    ");
    $stmt->execute([':hid' => $hotel_id, ':dep' => $dep_id]);
    $areas_raw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (!$areas_raw) {
        json_ok([
            'request' => [
                'hotel_name' => $hotel_name,
                'dep_id' => $dep_id,
                'department_name' => strv($myDep['dep_name'] ?? ''),
                'printed_scope' => 'department_areas',
            ],
            'areas' => [],
            'lang' => $lang,
        ], 'OK');
    }

    $area_ids = [];
    foreach ($areas_raw as $a) {
        $area_ids[] = (int)$a['area_id'];
    }

    $in = implode(',', array_fill(0, count($area_ids), '?'));

    // Active assignments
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
        if ($label !== '' && $pos !== '') {
            $label .= ' - ' . $pos;
        }

        $aid = (int)$row['area_id'];
        $assignments_map[$aid][] = [
            'assignment_id' => (int)$row['assignment_id'],
            'user_id'       => (int)$row['user_id'],
            'label'         => $label,
            'assigned_at'   => $row['assigned_at'] ?? null,
        ];
    }

    $areas = [];
    foreach ($areas_raw as $a) {
        $aid = (int)$a['area_id'];
        $areas[] = [
            'area_id' => $aid,
            'area_name' => strv($a['area_name'] ?? ''),
            'sort_order' => (int)($a['sort_order'] ?? 0),
            'assignments' => $assignments_map[$aid] ?? [],
            'assignments_count' => isset($assignments_map[$aid]) ? count($assignments_map[$aid]) : 0,
        ];
    }

    json_ok([
        'request' => [
            'hotel_name' => $hotel_name,
            'dep_id' => $dep_id,
            'department_name' => strv($myDep['dep_name'] ?? ''),
            'printed_scope' => 'department_areas',
        ],
        'areas' => $areas,
        'lang' => $lang,
    ], 'OK');

} catch (Throwable $e) {
    json_fail('Server error', ['error' => $e->getMessage()]);
}