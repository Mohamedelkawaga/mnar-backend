<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

$active_only = (int)($_GET['active_only'] ?? 1);

$hotel_id = (int)($auth_user['hotel_id'] ?? $auth_user['hotel']['hotel_id'] ?? 0);
if ($hotel_id <= 0) {
    json_fail('Unauthorized (missing hotel_id)', 401);
}

try {

    // -------------------- ROOMS (scoped to authenticated hotel) --------------------
    $roomsSql = "
        SELECT r.room_id, r.room_no
        FROM rooms r
        WHERE r.hotel_id = :hid
    ";
    if ($active_only === 1) {
        $roomsSql .= " AND (r.is_active = 1 OR r.is_active IS NULL) ";
    }
    $roomsSql .= " ORDER BY CAST(r.room_no AS UNSIGNED) ";

    $stmtRooms = $pdo->prepare($roomsSql);
    $stmtRooms->execute([':hid' => $hotel_id]);
    $roomsRaw = $stmtRooms->fetchAll(PDO::FETCH_ASSOC);

    $rooms = [];
    foreach ($roomsRaw as $r) {
        $rooms[] = [
            'room_id' => (int)($r['room_id'] ?? 0),
            'room_no' => strv($r['room_no'] ?? ''),
        ];
    }

    // ----------------- DEPARTMENTS (no hotel_id in your schema) -----------------
    // Match get_order_dependencies.php style exactly
    $depsSql = "
        SELECT dep_id, dep_name
        FROM departments
        WHERE 1=1
    ";
    if ($active_only === 1) {
        $depsSql .= " AND (is_active = 1 OR is_active IS NULL) ";
    }
    $depsSql .= " ORDER BY dep_name ASC ";

    $stmtDeps = $pdo->query($depsSql);
    $depsRaw = $stmtDeps->fetchAll(PDO::FETCH_ASSOC);

    $departments = [];
    foreach ($depsRaw as $d) {
        $departments[] = [
            'dep_id' => (int)($d['dep_id'] ?? 0),
            'dep_name' => strv($d['dep_name'] ?? ''),
        ];
    }

    json_ok([
        'rooms' => $rooms,
        'departments' => $departments,
    ]);

} catch (Throwable $e) {
    // نفس نمط الملف المعتمد: بدون تفاصيل Exception
    json_fail('Server error', 500);
}
