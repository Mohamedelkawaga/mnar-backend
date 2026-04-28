<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/response.php';

try {
    // ✅ Auth context (auth_required.php provides $auth_user)
    $user_id  = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)(
        $auth_user['hotel_id']
        ?? $auth_user['hotel']['hotel_id']
        ?? 0
    );

    if ($user_id <= 0 || $hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    // Read JSON body or fallback to POST
    $data = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($data) || empty($data)) { $data = $_POST; }

    if (!isset($data['shift_state'])) {
        json_fail('shift_state is required');
    }

    $shift_state = trim((string)$data['shift_state']);

    $allowed = ['in_shift', 'out_shift'];
    if (!in_array($shift_state, $allowed, true)) {
        json_fail('Invalid shift_state. Allowed: in_shift, out_shift');
    }

    // ✅ Ensure user exists and belongs to same hotel
    $chk = $pdo->prepare("
        SELECT user_id, hotel_id, shift_state
        FROM users
        WHERE user_id = :user_id
          AND hotel_id = :hotel_id
          AND is_active = 1
        LIMIT 1
    ");
    $chk->execute([
        ':user_id'  => $user_id,
        ':hotel_id' => $hotel_id,
    ]);

    $row = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        http_response_code(404);
        json_fail('User not found');
    }

    // ✅ Update
    $upd = $pdo->prepare("
        UPDATE users
        SET shift_state = :shift_state,
            updated_at = NOW(),
            updated_by = :updated_by
        WHERE user_id = :user_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");

    $upd->execute([
        ':shift_state' => $shift_state,
        ':updated_by'  => $user_id,
        ':user_id'     => $user_id,
        ':hotel_id'    => $hotel_id,
    ]);

    json_ok([
        'user_id'     => $user_id,
        'hotel_id'    => $hotel_id,
        'shift_state' => $shift_state,
    ], 'Shift state updated');

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error');
}