<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

$lang = strtolower(strv($_GET['lang'] ?? 'en'));
if (!in_array($lang, ['en', 'ar'], true)) {
    json_fail('Invalid lang (allowed: en, ar)');
}

$hotel_id = (int)($auth_user['hotel_id'] ?? $auth_user['hotel']['hotel_id'] ?? 0);
if ($hotel_id <= 0) {
    json_fail('Unauthorized (missing hotel_id)');
}

try {
    // ROOMS (scoped to authenticated hotel)
    $stmtRooms = $pdo->prepare("
        SELECT r.room_id, r.room_no AS room_number, r.room_no, rt.type_name
        FROM rooms r
        INNER JOIN room_types rt ON rt.type_id = r.type_id
        WHERE r.hotel_id = :hid AND (r.is_active = 1 OR r.is_active IS NULL)
        ORDER BY CAST(r.room_no AS UNSIGNED)
    ");
    $stmtRooms->execute([':hid' => $hotel_id]);
    $rooms = $stmtRooms->fetchAll(PDO::FETCH_ASSOC);

    json_ok([
        'lang' => $lang,
        'rooms' => $rooms,
    ]);
} catch (Throwable $e) {
    echo json_fail('Server error');
}
