<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function intv($v): int
{
    return (int)($v ?? 0);
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $complaint_id = intv($data['complaint_id'] ?? 0);
    $rate         = intv($data['rate'] ?? 0);

    if ($complaint_id <= 0) {
        json_fail('Invalid complaint_id', 400);
    }

    if ($rate < 1 || $rate > 10) {
        json_fail('rate must be between 1 and 10', 400);
    }

    // ✅ تأكد إن الشكوى منتهية
    $stmt = $pdo->prepare("
        SELECT complaint_id, rate
        FROM guest_complaint
        WHERE complaint_id = :complaint_id
          AND hotel_id = :hotel_id
          AND state = 'finish'
        LIMIT 1
    ");
    $stmt->execute([
        ':complaint_id' => $complaint_id,
        ':hotel_id'     => $hotel_id,
    ]);

    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$complaint) {
        json_fail('Complaint not found or not finished', 400);
    }

    // ❌ منع التقييم مرتين (اختياري)
    if (!empty($complaint['rate'])) {
        json_fail('Already rated', 400);
    }

    // ✅ تحديث التقييم
    $stmt = $pdo->prepare("
        UPDATE guest_complaint
        SET rate = :rate
        WHERE complaint_id = :complaint_id
          AND hotel_id = :hotel_id
          AND state = 'finish'
        LIMIT 1
    ");

    $stmt->execute([
        ':rate'         => $rate,
        ':complaint_id' => $complaint_id,
        ':hotel_id'     => $hotel_id,
    ]);
    try {
  
    $rateLabel = "Guest rated complaint with {$rate}/10";

   
    $stmtUser = $pdo->prepare("
        SELECT u.full_name, p.position_name
        FROM users u
        LEFT JOIN users_departments ud
          ON ud.user_id = u.user_id
         AND ud.hotel_id = :h
         AND ud.is_primary = 1
        LEFT JOIN positions p
          ON p.position_id = ud.position_id
        WHERE u.user_id = :u
          AND u.hotel_id = :h
        LIMIT 1
    ");
    $stmtUser->execute([
        ':u' => $user_id,
        ':h' => $hotel_id,
    ]);

    $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];

    $byLabel = trim(
        (string)($userRow['full_name'] ?? '')
        . (empty($userRow['position_name']) ? '' : ' · ' . $userRow['position_name'])
    );

    if ($byLabel === '') {
        $byLabel = 'User #' . $user_id;
    }

    $commentText = "{$rateLabel} by {$byLabel}";

   
    $stmt = $pdo->prepare("
        INSERT INTO comments
          (hotel_id, entity_type, entity_id, source_type, user_id, preset_key, comment_text, parent_id, created_at, is_deleted)
        VALUES
          (:h, 'GUEST_COMPLAINT', :eid, 'MNAR_SYSTEM', :uid, NULL, :txt, NULL, NOW(), 0)
    ");

    $stmt->execute([
        ':h'   => $hotel_id,
        ':eid' => $complaint_id,
        ':uid' => $user_id,
        ':txt' => $commentText,
    ]);

} catch (Throwable $ignore) {
   
}

    if ($stmt->rowCount() < 1) {
        json_fail('No changes made', 400);
    }

    json_ok([
        'complaint_id' => $complaint_id,
        'rate'         => $rate,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}