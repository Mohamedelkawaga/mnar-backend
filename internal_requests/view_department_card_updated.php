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
    if ($cached !== null) {
        return $cached;
    }

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        $cached = [];
        return $cached;
    }

    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

function input_param(string $key) {
    if (isset($_GET[$key])) return $_GET[$key];
    if (isset($_POST[$key])) return $_POST[$key];
    $json = read_json_body();
    return $json[$key] ?? null;
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        json_fail('Database connection error', 500);
    }

    $ir_raw  = input_param('ir_id');
    $dep_raw = input_param('dep_id');

    $ir_str  = strv($ir_raw);
    $dep_str = strv($dep_raw);

    if ($ir_str === '' || !ctype_digit($ir_str)) {
        json_fail('ir_id is required', 400);
    }

    if ($dep_str === '' || !ctype_digit($dep_str)) {
        json_fail('dep_id is required', 400);
    }

    $ir_id  = (int)$ir_str;
    $dep_id = (int)$dep_str;

    // Ensure request belongs to same hotel
    $stmt = $pdo->prepare("
        SELECT ir_id, hotel_id, created_by, title
        FROM internal_requests
        WHERE ir_id = ?
        LIMIT 1
    ");
    $stmt->execute([$ir_id]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$req) {
        json_fail('Request not found', 404);
    }

    if ((int)$req['hotel_id'] !== $hotel_id) {
        json_fail('Unauthorized', 401);
    }

    $created_by = (int)($req['created_by'] ?? 0);
    $title      = strv($req['title'] ?? '');

    // Only NEW -> PENDING
    $stmt = $pdo->prepare("
        SELECT status
        FROM internal_request_departments
        WHERE ir_id = ?
          AND dep_id = ?
        LIMIT 1
    ");
    $stmt->execute([$ir_id, $dep_id]);
    $deptCard = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$deptCard) {
        json_fail('Department card not found', 404);
    }

    if (($deptCard['status'] ?? '') !== 'NEW') {
        json_fail('Department card is not NEW', 400);
    }

    $pdo->beginTransaction();

    // 1) Move department card NEW -> PENDING
    try {
        $stmt = $pdo->prepare("
            UPDATE internal_request_departments
               SET status = 'PENDING',
                   ack_at = NOW(),
                   ack_by = ?
             WHERE ir_id = ?
               AND dep_id = ?
               AND status = 'NEW'
        ");
        $stmt->execute([$user_id, $ir_id, $dep_id]);
    } catch (Throwable $e) {
        // fallback if ack_by column does not exist
        $stmt = $pdo->prepare("
            UPDATE internal_request_departments
               SET status = 'PENDING',
                   ack_at = NOW()
             WHERE ir_id = ?
               AND dep_id = ?
               AND status = 'NEW'
        ");
        $stmt->execute([$ir_id, $dep_id]);
    }

    if ($stmt->rowCount() < 1) {
        throw new RuntimeException('No changes made');
    }

    // 2) Register acknowledgement on main entity
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM acknowledgements
        WHERE entity_type = 'INTERNAL_REQUEST'
          AND entity_id = :entity_id
          AND user_id = :user_id
    ");
    $stmt->execute([
        ':entity_id' => $ir_id,
        ':user_id'   => $user_id,
    ]);

    if ((int)$stmt->fetchColumn() === 0) {
        $stmt = $pdo->prepare("
            INSERT INTO acknowledgements
                (entity_type, entity_id, user_id, ack_type, ack_at)
            VALUES
                ('INTERNAL_REQUEST', :entity_id, :user_id, 'AGREED', NOW())
        ");
        $stmt->execute([
            ':entity_id' => $ir_id,
            ':user_id'   => $user_id,
        ]);
    }

    // 3) Resolve actor label
    $stmt = $pdo->prepare("
        SELECT u.full_name, p.position_name
        FROM users u
        LEFT JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = :hotel_id
           AND ud.is_primary = 1
        LEFT JOIN positions p
            ON p.position_id = ud.position_id
        WHERE u.user_id = :user_id
          AND u.hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':user_id'  => $user_id,
        ':hotel_id' => $hotel_id,
    ]);
    $actor = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $actorLabel = trim(
        (string)($actor['full_name'] ?? '') .
        (empty($actor['position_name']) ? '' : ' · ' . (string)$actor['position_name'])
    );

    if ($actorLabel === '') {
        $actorLabel = 'User #' . $user_id;
    }

    // 4) Add system comment
    $commentText = "Acknowledged and work started by {$actorLabel} for department #{$dep_id}";

    $stmt = $pdo->prepare("
        INSERT INTO comments
        (
            hotel_id,
            entity_type,
            entity_id,
            user_id,
            parent_id,
            preset_key,
            comment_text,
            source_type,
            created_at,
            is_deleted
        )
        VALUES
        (
            :hotel_id,
            'INTERNAL_REQUEST',
            :entity_id,
            :user_id,
            NULL,
            'ACK_AGREED',
            :comment_text,
            'MNAR_SYSTEM',
            NOW(),
            0
        )
    ");
    $stmt->execute([
        ':hotel_id'     => $hotel_id,
        ':entity_id'    => $ir_id,
        ':user_id'      => $user_id,
        ':comment_text' => $commentText,
    ]);

    // 5) Notify request creator
    if ($created_by > 0 && $created_by !== $user_id) {
        $notifTitle = 'Internal Request Acknowledged';
        $notifBody  = 'Request acknowledged and work started by ' . $actorLabel;

        notif_insert($pdo, [
            'hotel_id'      => $hotel_id,
            'user_id'       => $created_by,
            'actor_user_id' => $user_id,
            'entity_type'   => 'INTERNAL_REQUEST',
            'entity_id'     => $ir_id,
            'title'         => $notifTitle,
            'body'          => $notifBody,
            'notif_type'    => 'ACK_AGREED',
            'event_key'     => "INTERNAL_REQUEST:{$ir_id}:DEP:{$dep_id}:ACK_AGREED",
        ]);
    }

    $pdo->commit();

    $stmt = $pdo->prepare("
        SELECT *
        FROM internal_request_departments
        WHERE ir_id = ?
          AND dep_id = ?
        LIMIT 1
    ");
    $stmt->execute([$ir_id, $dep_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_fail('Department card not found', 404);
    }

    json_ok($row);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    json_fail('Server error', 500);
}