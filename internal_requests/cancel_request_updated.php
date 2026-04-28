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

    $ir_raw = input_param('ir_id');
    $ir_str = strv($ir_raw);

    if ($ir_str === '' || !ctype_digit($ir_str)) {
        json_fail('ir_id is required', 400);
    }

    $ir_id = (int)$ir_str;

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

    $title = strv($req['title'] ?? '');

    $stmt = $pdo->prepare("
        SELECT dep_id
        FROM internal_request_departments
        WHERE ir_id = ?
    ");
    $stmt->execute([$ir_id]);

    $departments = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    $departments = array_values(array_unique(array_filter($departments, static fn($v) => $v > 0)));

    $pdo->beginTransaction();

    $pdo->prepare("
        UPDATE internal_requests
        SET status = 'CANCELED'
        WHERE ir_id = ?
    ")->execute([$ir_id]);

    $pdo->prepare("
        UPDATE internal_request_departments
        SET status = 'CANCELED'
        WHERE ir_id = ?
          AND status <> 'DONE'
    ")->execute([$ir_id]);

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

        $userIds = [];

        if (!empty($departments)) {
            $in = implode(',', array_fill(0, count($departments), '?'));

            $stUsers = $pdo->prepare("
                SELECT DISTINCT u.user_id
                FROM users u
                INNER JOIN users_departments ud
                    ON ud.user_id = u.user_id
                   AND ud.hotel_id = u.hotel_id
                WHERE u.hotel_id = ?
                  AND u.is_active = 1
                  AND ud.dep_id IN ($in)
            ");
            $stUsers->execute(array_merge([$hotel_id], $departments));

            $userIds = array_map('intval', $stUsers->fetchAll(PDO::FETCH_COLUMN));
            $userIds = array_values(array_unique(array_filter($userIds)));
        }

        if (!empty($userIds)) {
            $body = 'Internal request canceled by ' . $actor_name;
            if ($title !== '') {
                $body .= ' | ' . $title;
            }

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'INTERNAL_REQUEST',
                'entity_id'     => $ir_id,
                'title'         => 'Internal Request Canceled',
                'body'          => $body,
                'notif_type'    => 'CANCELED',
                'event_key'     => "INTERNAL_REQUEST:{$ir_id}:CANCELED",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $e2) {
        // Never fail cancel because notifications failed.
    }

    $pdo->commit();

    json_ok([
        'ir_id'  => $ir_id,
        'status' => 'CANCELED',
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    json_fail('Server error', 500);
}