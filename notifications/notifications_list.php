<?php



declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function intv($v, int $default = 0): int {
    if ($v === null || $v === '') return $default;
    return (int)$v;
}
function strv($v): string {
    return trim((string)($v ?? ''));
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $limit  = intv($_GET['limit'] ?? 50, 50);
    $offset = intv($_GET['offset'] ?? 0, 0);

    // ✅ NEW (optional delta)
    $after_id = intv($_GET['after_id'] ?? 0, 0);
    if ($after_id < 0) $after_id = 0;

    // sane limits
    if ($limit <= 0) $limit = 50;
    if ($limit > 200) $limit = 200;
    if ($offset < 0) $offset = 0;

    $only_unread = strv($_GET['only_unread'] ?? '');
    $only_unread = ($only_unread === '1' || strtolower($only_unread) === 'true');

    $sql = "
        SELECT
            n.notif_id,
            n.hotel_id,
            n.user_id,
            n.actor_user_id,
            n.entity_type,
            n.entity_id,
            n.title,
            n.body,
            n.is_read,
            n.read_at,
            n.created_at,
            n.updated_at,
            n.event_key,
            n.notif_type,
            au.full_name AS actor_full_name
        FROM notifications n
        LEFT JOIN users au
          ON au.user_id = n.actor_user_id
        WHERE n.hotel_id = :hotel
          AND n.user_id  = :user
    ";

    if ($only_unread) {
        $sql .= " AND n.is_read = 0 ";
    }

    // ✅ NEW (delta filter)
    if ($after_id > 0) {
        $sql .= " AND n.notif_id > :after_id ";
    }

    // ✅ ordering mode
    if ($after_id > 0) {
        // delta mode
        $sql .= "
            ORDER BY n.notif_id ASC
            LIMIT :limit
        ";
    } else {
        // legacy pagination mode
        $sql .= "
            ORDER BY n.created_at DESC, n.notif_id DESC
            LIMIT :limit OFFSET :offset
        ";
    }

    $st = $pdo->prepare($sql);
    $st->bindValue(':hotel', $hotel_id, PDO::PARAM_INT);
    $st->bindValue(':user',  $user_id,  PDO::PARAM_INT);
    $st->bindValue(':limit', $limit,    PDO::PARAM_INT);

    if ($after_id > 0) {
        $st->bindValue(':after_id', $after_id, PDO::PARAM_INT);
    } else {
        $st->bindValue(':offset', $offset, PDO::PARAM_INT);
    }

    $st->execute();
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    json_ok([
        'limit' => $limit,
        'offset' => $offset,
        'after_id' => $after_id,
        'items' => $rows,
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}