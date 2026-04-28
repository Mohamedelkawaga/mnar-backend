<?php



declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

/**
 * Create notifications for a newly created guest request:
 * - Send to STAFF in same department who are in_shift
 * - Exclude created_by (the creator)
 * - Uses entity_type = 'GUEST_REQUEST'
 * - Uses notif_type = 'CREATED'
 * - Uses per-user event_key to avoid duplicates
 */
function notify_guest_request_created(PDO $pdo, int $hotel_id, int $req_id, int $dep_id, int $created_by, string $details): void {

    // NOTE: notif_type enum is extendable; we use 'CREATED' here.
    // IMPORTANT: internal notifications only (no push logic here).

    $sql = "
        INSERT IGNORE INTO notifications
          (hotel_id, user_id, actor_user_id, entity_type, entity_id, title, body, is_read, created_at, updated_at, event_key, notif_type)
        SELECT
          :hotel_id AS hotel_id,
          ud.user_id AS user_id,
          :actor_user_id AS actor_user_id,
          'GUEST_REQUEST' AS entity_type,
          :entity_id AS entity_id,
          CONCAT('New Guest Request #', :entity_id) AS title,
          :body AS body,
          0 AS is_read,
          NOW() AS created_at,
          NOW() AS updated_at,
          CONCAT('GR:', :entity_id, ':CREATED:', ud.user_id) AS event_key,
          'CREATED' AS notif_type
        FROM users_departments ud
        INNER JOIN users u
          ON u.user_id   = ud.user_id
         AND u.hotel_id  = ud.hotel_id
         AND u.is_active = 1
        WHERE ud.hotel_id = :hotel_id
          AND ud.dep_id   = :dep_id
          AND u.role      = 'STAFF'
          AND u.shift_state = 'in_shift'
          AND ud.user_id <> :created_by
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':hotel_id'       => $hotel_id,
        ':dep_id'         => $dep_id,
        ':entity_id'      => $req_id,
        ':actor_user_id'  => $created_by,
        ':created_by'     => $created_by,
        ':body'           => $details,
    ]);
}

try {
    // hotel/user are taken ONLY from token
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];

    $room_id = (int)($data['room_id'] ?? 0);
    if ($room_id <= 0) {
        json_fail('Invalid room_id', 400);
    }

    $req_type_in = strtoupper(strv($data['request_type'] ?? ''));
    $allowed_types = ['REQUEST', 'DEFECT', 'FREE REASON'];
    if ($req_type_in !== '' && !in_array($req_type_in, $allowed_types, true)) {
        json_fail('Invalid request_type', 400);
    }

    $reason_id_raw = $data['reason_id'] ?? null;
    $reason_id = null;
    if ($reason_id_raw !== null && $reason_id_raw !== '' && (int)$reason_id_raw > 0) {
        $reason_id = (int)$reason_id_raw;
    }

    $details_free = strv($data['details'] ?? '');

    // sla_minutes: hotel default comes from session, but the request may override it
    // within an allowed range (e.g., urgent cases can have a shorter SLA).
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }

    $session_sla = (int)($_SESSION['sla_minutes'] ?? 0);
    if ($session_sla <= 0) {
        $session_sla = 30;
    }

    // Allowed override range
    $min_sla = 5;
    $max_sla = 300;

    // If app sends sla_minutes, accept it if it's within range; otherwise use hotel default.
    if (array_key_exists('sla_minutes', $data)) {
        $sla_in = (int)($data['sla_minutes'] ?? 0);
        if ($sla_in < $min_sla || $sla_in > $max_sla) {
            json_fail('Invalid sla_minutes', 400);
        }
        $sla_minutes = $sla_in;
    } else {
        // Ensure the session default itself is sane
        if ($session_sla < $min_sla) $session_sla = $min_sla;
        if ($session_sla > $max_sla) $session_sla = $max_sla;
        $sla_minutes = $session_sla;
    }

    // dep_id can be provided for FREE REASON (or when reason has no default department)
    $dep_id_in = (int)($data['dep_id'] ?? 0);

    $request_type = $req_type_in;
    $dep_id = $dep_id_in;
    $details = $details_free;

    if ($reason_id !== null) {
        $stmt = $pdo->prepare("
            SELECT reason_name_en, reason_group, default_department_id
            FROM reasons
            WHERE reason_id = :rid AND is_active = 1
            LIMIT 1
        ");
        $stmt->execute([':rid' => $reason_id]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$r) {
            json_fail('Invalid reason_id', 400);
        }

        $reason_name_en = strv($r['reason_name_en'] ?? '');
        $reason_group   = strtoupper(strv($r['reason_group'] ?? ''));
        $default_dep_id = (int)($r['default_department_id'] ?? 0);

        if ($reason_name_en === '' || ($reason_group !== 'REQUEST' && $reason_group !== 'DEFECT')) {
            json_fail('Invalid reason data', 400);
        }

        // Force request_type from reason_group to avoid mismatches
        $request_type = $reason_group;

        // Department selection:
        // - If the user selected dep_id, respect it.
        // - Otherwise fall back to default_department_id from reasons (if any).
        if ($dep_id_in > 0) {
            $dep_id = $dep_id_in;
        } elseif ($default_dep_id > 0) {
            $dep_id = $default_dep_id;
        }

        // details must contain reason name, plus optional free details
        if ($details_free !== '') {
            $details = $reason_name_en . ' - ' . $details_free;
        } else {
            $details = $reason_name_en;
        }
    }

    if ($request_type === '') {
        // If no type supplied, infer for FREE REASON when no reason selected
        $request_type = ($reason_id === null) ? 'FREE REASON' : $request_type;
    }

    if (!in_array($request_type, $allowed_types, true)) {
        json_fail('Invalid request_type', 400);
    }

    if ($details === '') {
        json_fail('Details are required', 400);
    }

    if ($dep_id <= 0) {
        json_fail('Invalid dep_id', 400);
    }

    // Validate department exists + active
    $stmt = $pdo->prepare("
        SELECT dep_id
        FROM departments
        WHERE dep_id = :dep_id AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([':dep_id' => $dep_id]);
    $dep_ok = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$dep_ok) {
        json_fail('Invalid department', 400);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO guest_requests
        (hotel_id, dep_id, room_id, request_type, reason_id, details, status, sla_minutes, created_by, created_at)
        VALUES
        (:hotel_id, :dep_id, :room_id, :request_type, :reason_id, :details, 'PENDING', :sla_minutes, :created_by, NOW())
    ");

    $stmt->execute([
        ':hotel_id'     => $hotel_id,
        ':dep_id'       => $dep_id,
        ':room_id'      => $room_id,
        ':request_type' => $request_type,
        ':reason_id'    => $reason_id,
        ':details'      => $details,
        ':sla_minutes'  => $sla_minutes,
        ':created_by'   => $user_id,
    ]);

    $req_id = (int)$pdo->lastInsertId();

    // ✅ Internal notifications (STAFF in_shift within dep, exclude creator)
    notify_guest_request_created($pdo, $hotel_id, $req_id, $dep_id, $user_id, $details);

    $pdo->commit();

    json_ok([
        'req_id'        => $req_id,
        'status'        => 'PENDING',
        'dep_id'        => $dep_id,
        'request_type'  => $request_type,
        'sla_minutes'   => $sla_minutes,
    ], 'OK');

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_fail($e->getMessage(), 200);
}