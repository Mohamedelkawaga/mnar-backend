<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

ini_set('display_errors', '0');

function parse_rooms(string $input): array {
    $input = str_replace(["\n", ";", "|"], ",", trim($input));
    if ($input === '') return [];

    $parts = array_filter(array_map('trim', explode(',', $input)), fn($x) => $x !== '');

    $set = [];
    foreach ($parts as $p) {
        if (strpos($p, '-') !== false) {
            $seg = array_map('trim', explode('-', $p));
            if (count($seg) === 2) {
                $start = (int)$seg[0];
                $end   = (int)$seg[1];
                if ($start > 0 && $end >= $start) {
                    for ($i = $start; $i <= $end; $i++) $set[(string)$i] = true;
                    continue;
                }
            }
        }
        $set[$p] = true;
    }

    $list = array_keys($set);
    sort($list, SORT_NATURAL | SORT_FLAG_CASE);
    return $list;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    json_fail('Method not allowed');
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    json_fail('Invalid JSON body');
}

$current_user_id  = (int)($auth_user['user_id'] ?? 0);
$current_hotel_id = (int)($auth_user['hotel_id'] ?? 0);
$current_role     = (string)($auth_user['role'] ?? '');

$area_id  = (int)($input['area_id'] ?? 0);
$type_id  = (int)($input['type_id'] ?? 0);
$roomsStr = trim((string)($input['rooms'] ?? ''));

if ($current_user_id <= 0 || $current_hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
}
if ($current_role !== 'HOTEL_ADMIN') {
    http_response_code(403);
    json_fail('Only HOTEL_ADMIN allowed');
}

if ($area_id <= 0) {
    http_response_code(400);
    json_fail('area_id is required');
}
if ($type_id <= 0) {
    http_response_code(400);
    json_fail('type_id is required');
}
if ($roomsStr === '') {
    http_response_code(400);
    json_fail('rooms is required');
}

try {
    // Validate type belongs to hotel and active
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_types WHERE type_id = ? AND hotel_id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$type_id, $current_hotel_id]);
    if ((int)$stmt->fetchColumn() === 0) {
        http_response_code(400);
        json_fail('Invalid type_id');
    }

    // Validate area belongs to hotel and active
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_areas WHERE area_id = ? AND hotel_id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$area_id, $current_hotel_id]);
    if ((int)$stmt->fetchColumn() === 0) {
        http_response_code(400);
        json_fail('Invalid area_id');
    }

    $roomNos = parse_rooms($roomsStr);
    if (count($roomNos) === 0) {
        http_response_code(400);
        json_fail('No valid rooms found');
    }

    $pdo->beginTransaction();

    $check = $pdo->prepare("SELECT COUNT(*) FROM rooms WHERE hotel_id = ? AND room_no = ? AND is_active = 1");
    $insert = $pdo->prepare("
        INSERT INTO rooms (hotel_id, type_id, area_id, room_no, is_active, created_at)
        VALUES (?, ?, ?, ?, 1, NOW())
    ");

    $inserted = 0;
    $skipped = 0;

    foreach ($roomNos as $no) {
        $check->execute([$current_hotel_id, $no]);
        $exists = (int)$check->fetchColumn() > 0;

        if ($exists) {
            $skipped++;
            continue;
        }

        $insert->execute([$current_hotel_id, $type_id, $area_id, $no]);
        $inserted++;
    }

    $pdo->commit();

    json_ok([
        'inserted' => $inserted,
        'skipped' => $skipped,
    ], 'Rooms saved successfully');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    json_fail('Server error');
}