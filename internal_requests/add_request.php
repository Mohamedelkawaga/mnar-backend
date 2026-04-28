<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/notifications.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

function read_json_body(): array {
    static $cached = null;
    if ($cached !== null) return $cached;

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        $cached = [];
        return $cached;
    }

    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = read_json_body();

    $title   = strv($data['title'] ?? '');
    $details = $data['details'] ?? null;

    $rooms       = $data['rooms'] ?? null;
    $departments = $data['departments'] ?? null;

    if ($title === '') {
        json_fail('title is required', 400);
    }

    if (!is_array($rooms) || count($rooms) === 0) {
        json_fail('rooms must be a non-empty array', 400);
    }

    if (!is_array($departments) || count($departments) === 0) {
        json_fail('departments must be a non-empty array', 400);
    }

    $rooms = array_values(array_unique(array_map('intval', $rooms)));
    $departments = array_values(array_unique(array_map('intval', $departments)));

    foreach ($rooms as $v) {
        if ($v <= 0) {
            json_fail('rooms contains invalid value', 400);
        }
    }

    foreach ($departments as $v) {
        if ($v <= 0) {
            json_fail('departments contains invalid value', 400);
        }
    }

    $stmt = $pdo->prepare("
        SELECT user_id
        FROM users
        WHERE user_id = ?
          AND hotel_id = ?
          AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([$user_id, $hotel_id]);

    if (!$stmt->fetchColumn()) {
        json_fail('Unauthorized', 401);
    }

    $resolved_room_ids = [];

    $placeholders = implode(',', array_fill(0, count($rooms), '?'));
    $params = $rooms;
    array_unshift($params, $hotel_id);

    $stmt = $pdo->prepare("
        SELECT room_id
        FROM rooms
        WHERE hotel_id = ?
          AND room_id IN ($placeholders)
          AND (is_active = 1 OR is_active IS NULL)
    ");
    $stmt->execute($params);

    $as_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($as_ids as $rid) {
        $resolved_room_ids[(int)$rid] = true;
    }

    $not_resolved = array_values(array_diff($rooms, array_map('intval', $as_ids)));

    if (count($not_resolved) > 0) {
        $placeholders2 = implode(',', array_fill(0, count($not_resolved), '?'));
        $params2 = array_map('strval', $not_resolved);
        array_unshift($params2, $hotel_id);

        $stmt = $pdo->prepare("
            SELECT room_id
            FROM rooms
            WHERE hotel_id = ?
              AND room_no IN ($placeholders2)
              AND (is_active = 1 OR is_active IS NULL)
        ");
        $stmt->execute($params2);

        $as_nos = $stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($as_nos as $rid) {
            $resolved_room_ids[(int)$rid] = true;
        }
    }

    $resolved_room_ids = array_keys($resolved_room_ids);

    if (count($resolved_room_ids) !== count($rooms)) {
        json_fail('Some rooms are not valid for this hotel', 400);
    }

    $phDep = implode(',', array_fill(0, count($departments), '?'));

    $stmt = $pdo->prepare("
        SELECT dep_id
        FROM departments
        WHERE dep_id IN ($phDep)
          AND is_active = 1
    ");
    $stmt->execute($departments);

    $valid_deps = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (count($valid_deps) !== count($departments)) {
        json_fail('Some departments are not valid', 400);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO internal_requests (hotel_id, title, details, created_by)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$hotel_id, $title, $details, $user_id]);

    $ir_id = (int)$pdo->lastInsertId();

    $stmtRoom = $pdo->prepare("
        INSERT INTO internal_request_rooms (ir_id, room_id)
        VALUES (?, ?)
    ");

    foreach ($resolved_room_ids as $room_id) {
        $stmtRoom->execute([$ir_id, (int)$room_id]);
    }

    $stmtDep = $pdo->prepare("
        INSERT INTO internal_request_departments (ir_id, dep_id)
        VALUES (?, ?)
    ");

    foreach ($departments as $dep_id) {
        $stmtDep->execute([$ir_id, (int)$dep_id]);
    }

    /*
    ============================================
    SEND NOTIFICATIONS
    ============================================
    */

    $in = implode(',', array_fill(0, count($departments), '?'));

    $stmtUsers = $pdo->prepare("
        SELECT DISTINCT u.user_id
        FROM users u
        INNER JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = u.hotel_id
        WHERE u.hotel_id = ?
          AND u.is_active = 1
          AND ud.dep_id IN ($in)
    ");

    $stmtUsers->execute(array_merge([$hotel_id], $departments));
    $userIds = array_map('intval', $stmtUsers->fetchAll(PDO::FETCH_COLUMN));
    $userIds = array_values(array_unique(array_filter($userIds)));

    $userIds = array_values(
        array_filter($userIds, static fn($id) => (int)$id !== $user_id)
    );

    if (!empty($userIds)) {
        $body = 'New internal request added';
        if ($title !== '') {
            $body .= ' | ' . $title;
        }

        $base = [
            'hotel_id'      => $hotel_id,
            'actor_user_id' => $user_id,
            'entity_type'   => 'INTERNAL_REQUEST',
            'entity_id'     => $ir_id,
            'title'         => 'Internal Request Added',
            'body'          => $body,
            'notif_type'    => 'ADDED_NEW',
            'event_key'     => "INTERNAL_REQUEST:{$ir_id}:ADDED_NEW",
        ];

        notif_broadcast($pdo, $userIds, $base);
    }

    $pdo->commit();

    json_ok([
        'ir_id' => $ir_id,
        'rooms' => $resolved_room_ids,
        'departments' => $departments,
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    json_fail('Server error', 500);
}