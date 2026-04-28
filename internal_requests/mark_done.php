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

    $data = read_json_body();
    $ir_id  = (int)($data['ir_id'] ?? 0);
    $dep_id = (int)($data['dep_id'] ?? 0);

    if ($ir_id <= 0) {
        json_fail('Invalid ir_id', 400);
    }
    if ($dep_id <= 0) {
        json_fail('Invalid dep_id', 400);
    }

    $stmt = $pdo->prepare("
        SELECT ir_id, hotel_id, created_by, title
        FROM internal_requests
        WHERE ir_id = ?
        LIMIT 1
    ");
    $stmt->execute([$ir_id]);
    $requestRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$requestRow) {
        json_fail('Request not found', 404);
    }

    $req_hotel   = (int)($requestRow['hotel_id'] ?? 0);
    $created_by  = (int)($requestRow['created_by'] ?? 0);
    $requestTitle = strv($requestRow['title'] ?? '');

    if ($req_hotel !== $hotel_id) {
        json_fail('Unauthorized', 401);
    }

    $stmt = $pdo->prepare("
        UPDATE internal_request_departments
        SET status = 'DONE',
            done_by = ?,
            done_at = NOW()
        WHERE ir_id = ?
          AND dep_id = ?
          AND status = 'PENDING'
    ");
    $stmt->execute([$user_id, $ir_id, $dep_id]);

    if ($stmt->rowCount() < 1) {
        json_fail('Department card not found or not pending', 400);
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM internal_request_departments
        WHERE ir_id = ?
          AND status IN ('NEW', 'PENDING')
    ");
    $stmt->execute([$ir_id]);

    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->prepare("
            UPDATE internal_requests
            SET status = 'DONE'
            WHERE ir_id = ?
        ")->execute([$ir_id]);
    }

    try {
        $stName = $pdo->prepare("
            SELECT full_name
            FROM users
            WHERE user_id = :uid
              AND hotel_id = :hotel_id
            LIMIT 1
        ");
        $stName->execute([
            ':uid'      => $user_id,
            ':hotel_id' => $hotel_id,
        ]);

        $actor_name = strv($stName->fetchColumn());
        if ($actor_name === '') {
            $actor_name = 'User #' . $user_id;
        }

        $recipientIds = [];

        if ($created_by > 0 && $created_by !== $user_id) {
            $recipientIds[$created_by] = true;
        }

        $stAssigned = $pdo->prepare("
            SELECT DISTINCT assigned_to
            FROM assignments
            WHERE hotel_id = :hotel_id
              AND entity_type = 'INTERNAL_REQUEST'
              AND entity_id = :ir_id
              AND assigned_to IS NOT NULL
        ");
        $stAssigned->execute([
            ':hotel_id' => $hotel_id,
            ':ir_id'    => $ir_id,
        ]);

        foreach ($stAssigned->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $uid = (int)$uid;
            if ($uid > 0 && $uid !== $user_id) {
                $recipientIds[$uid] = true;
            }
        }

        $stManagers = $pdo->prepare("
            SELECT DISTINCT u.user_id
            FROM users u
            INNER JOIN users_departments ud
                ON ud.user_id = u.user_id
               AND ud.hotel_id = u.hotel_id
            WHERE u.hotel_id = :hotel_id
              AND u.is_active = 1
              AND ud.dep_id = :dep_id
              AND u.role = 'MANAGER'
        ");
        $stManagers->execute([
            ':hotel_id' => $hotel_id,
            ':dep_id'   => $dep_id,
        ]);

        foreach ($stManagers->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $uid = (int)$uid;
            if ($uid > 0 && $uid !== $user_id) {
                $recipientIds[$uid] = true;
            }
        }

        $userIds = array_values(array_keys($recipientIds));

        if (!empty($userIds)) {
            $body = 'Internal request department card completed by ' . $actor_name;
            if ($requestTitle !== '') {
                $body .= ' | ' . $requestTitle;
            }

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'INTERNAL_REQUEST',
                'entity_id'     => $ir_id,
                'title'         => 'Internal Request Updated',
                'body'          => $body,
                'notif_type'    => 'UPDATED',
                'event_key'     => "INTERNAL_REQUEST:{$ir_id}:DEP:{$dep_id}:DONE",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // Never fail action because notifications failed.
    }

    json_ok([
        'ir_id'  => $ir_id,
        'dep_id' => $dep_id,
        'status' => 'DONE',
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}