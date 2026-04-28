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
    if ((int)$req['created_by'] !== $user_id) {
        json_fail('Forbidden', 403);
    }

    $stmt = $pdo->prepare("
        SELECT status
        FROM internal_request_departments
        WHERE ir_id = ?
          AND dep_id = ?
        LIMIT 1
    ");
    $stmt->execute([$ir_id, $dep_id]);
    $card = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$card) {
        json_fail('Department card not found', 404);
    }
    if (($card['status'] ?? '') === 'DONE') {
        json_fail('Cannot cancel a DONE department card', 400);
    }
    if (($card['status'] ?? '') === 'CANCELED') {
        json_ok([
            'ir_id'  => $ir_id,
            'dep_id' => $dep_id,
            'status' => 'CANCELED',
        ]);
    }

    $pdo->prepare("
        UPDATE internal_request_departments
        SET status = 'CANCELED'
        WHERE ir_id = ?
          AND dep_id = ?
    ")->execute([$ir_id, $dep_id]);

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

        $stUsers = $pdo->prepare("
            SELECT DISTINCT u.user_id
            FROM users u
            INNER JOIN users_departments ud
                ON ud.user_id = u.user_id
               AND ud.hotel_id = u.hotel_id
            WHERE u.hotel_id = :hotel_id
              AND u.is_active = 1
              AND ud.dep_id = :dep_id
        ");
        $stUsers->execute([
            ':hotel_id' => $hotel_id,
            ':dep_id'   => $dep_id,
        ]);

        $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (!empty($userIds)) {
            $body = 'Department request canceled by ' . $actor_name . ' | Department #' . $dep_id;

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'INTERNAL_REQUEST',
                'entity_id'     => $ir_id,
                'title'         => 'Internal Request Canceled',
                'body'          => $body,
                'notif_type'    => 'CANCELED',
                'event_key'     => "INTERNAL_REQUEST:{$ir_id}:DEPARTMENT:{$dep_id}:CANCELED",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // do not block cancel if notifications fail
    }

    json_ok([
        'ir_id'  => $ir_id,
        'dep_id' => $dep_id,
        'status' => 'CANCELED',
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}