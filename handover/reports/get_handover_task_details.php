<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

ini_set('display_errors', '0');

/**
 * Small helpers (match project style).
 */
function strv(mixed $v): string {
  return trim((string)($v ?? ''));
}

function read_json_body(): array {
  static $cached = null;
  if ($cached !== null) return $cached;

  $raw = file_get_contents('php://input');
  if (!is_string($raw) || trim($raw) === '') {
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
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    json_fail('Method not allowed');
  }

  // Identity from token only (company standard)
  $user_id  = (int)($auth_user['user_id'] ?? 0);
  $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

  if ($user_id <= 0 || $hotel_id <= 0) {
    http_response_code(401);
    json_fail('Unauthorized');
  }

  $task_id = (int)input_param('task_id');
  $lang = strtolower(strv(input_param('lang'))) ?: 'en';
  if ($lang !== 'ar' && $lang !== 'en') $lang = 'en';

  if ($task_id <= 0) {
    http_response_code(400);
    json_fail('Missing task_id');
  }

  // ===== Hotel name =====
  $stmt = $pdo->prepare("
    SELECT hotel_name
    FROM hotels
    WHERE hotel_id = ?
    LIMIT 1
  ");
  $stmt->execute([$hotel_id]);
  $hotel = $stmt->fetch(PDO::FETCH_ASSOC);
  $hotel_name = (string)($hotel['hotel_name'] ?? '');

  // ===== Task details (Handover Task) =====
  // Notes:
  // - Send at = ht.created_at
  $stmt = $pdo->prepare("
    SELECT
      ht.task_id,
      ht.hotel_id,
      ht.dep_id,
      ht.reported_by,
      ht.created_by,
      ht.title,
      ht.room_id,
      ht.task_text,
      ht.notify_at,
      ht.status,
      ht.created_at,
      ht.done_by,
      ht.done_at,

      u.full_name AS created_by_name,

      IFNULL(p.position_name,'') AS created_by_position,
      IFNULL(d_creator.dep_name,'') AS created_by_department,

      IFNULL(d_to.dep_name,'') AS send_to_department,

      r.room_no,
      IFNULL(rt.type_name,'') AS room_type,
      IFNULL(ra.area_name,'') AS room_area,

      du.full_name AS done_by_name,
      IFNULL(dp.position_name,'') AS done_by_position,
      IFNULL(dd.dep_name,'') AS done_by_department

    FROM handover_tasks ht
    LEFT JOIN users u ON u.user_id = ht.created_by

    LEFT JOIN users_departments ud
      ON ud.user_id = u.user_id
      AND ud.hotel_id = :hotel_id
      AND ud.is_primary = 1
    LEFT JOIN departments d_creator ON d_creator.dep_id = ud.dep_id
    LEFT JOIN positions p ON p.position_id = ud.position_id

    LEFT JOIN departments d_to ON d_to.dep_id = ht.dep_id

    LEFT JOIN rooms r ON r.room_id = ht.room_id
    LEFT JOIN room_types rt ON rt.type_id = r.type_id
    LEFT JOIN room_areas ra
      ON ra.area_id = r.area_id
      AND (ra.hotel_id IS NULL OR ra.hotel_id = :hotel_id)

    LEFT JOIN users du ON du.user_id = ht.done_by
    LEFT JOIN users_departments dud
      ON dud.user_id = du.user_id
      AND dud.hotel_id = :hotel_id
      AND dud.is_primary = 1
    LEFT JOIN departments dd ON dd.dep_id = dud.dep_id
    LEFT JOIN positions dp ON dp.position_id = dud.position_id

    WHERE ht.task_id = :task_id AND ht.hotel_id = :hotel_id
    LIMIT 1
  ");
  $stmt->execute([
    ':task_id' => $task_id,
    ':hotel_id' => $hotel_id,
  ]);
  $row = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$row) {
    http_response_code(404);
    json_fail('Task not found');
  }

  $request = [
    'hotel_name' => $hotel_name,

    'task_id' => (int)$row['task_id'],
    'hotel_id' => (int)$row['hotel_id'],
    'dep_id' => (int)$row['dep_id'],
    'room_id' => $row['room_id'] !== null ? (int)$row['room_id'] : null,

    'reported_by' => $row['reported_by'] !== null ? (string)$row['reported_by'] : null,

    'title' => (string)($row['title'] ?? ''),
    'task_text' => $row['task_text'] !== null ? (string)$row['task_text'] : '',

    'notify_at' => (string)($row['notify_at'] ?? ''),
    'status' => (string)($row['status'] ?? ''),
    'created_at' => (string)($row['created_at'] ?? ''), // Send at

    'created_by' => $row['created_by'] !== null ? (int)$row['created_by'] : null,
    'created_by_name' => (string)($row['created_by_name'] ?? ''),
    'created_by_position' => (string)($row['created_by_position'] ?? ''),
    'created_by_department' => (string)($row['created_by_department'] ?? ''),

    'send_to_department' => (string)($row['send_to_department'] ?? ''),

    'room_no' => (string)($row['room_no'] ?? ''),
    'room_type' => (string)($row['room_type'] ?? ''),
    'room_area' => (string)($row['room_area'] ?? ''),

    'done_by' => $row['done_by'] !== null ? (int)$row['done_by'] : null,
    'done_by_name' => $row['done_by_name'] !== null ? (string)$row['done_by_name'] : null,
    'done_by_position' => $row['done_by_position'] !== null ? (string)$row['done_by_position'] : null,
    'done_by_department' => $row['done_by_department'] !== null ? (string)$row['done_by_department'] : null,
    'done_at' => $row['done_at'] !== null ? (string)$row['done_at'] : null,
  ];

  // ===== Events (comments timeline) =====
  // - entity_type = 'HANDOVER'
  // - entity_id = task_id
  // - comment text fallback to preset_key
  $stmt = $pdo->prepare("
    SELECT
      c.comment_id,
      c.user_id,
      c.preset_key,
      c.comment_text,
      c.created_at,

      u.full_name AS user_name,

      IFNULL(p.position_name,'') AS user_position,
      IFNULL(d.dep_name,'') AS user_department,

      COALESCE(NULLIF(TRIM(c.comment_text), ''), NULLIF(TRIM(c.preset_key), ''), '-') AS event_text
    FROM comments c
    LEFT JOIN users u ON u.user_id = c.user_id

    LEFT JOIN users_departments ud
      ON ud.user_id = u.user_id
      AND ud.hotel_id = :hotel_id
      AND ud.is_primary = 1
    LEFT JOIN departments d ON d.dep_id = ud.dep_id
    LEFT JOIN positions p ON p.position_id = ud.position_id

    WHERE
      c.entity_type = 'HANDOVER'
      AND c.entity_id = :task_id
      AND c.hotel_id = :hotel_id
      AND c.is_deleted = 0
    ORDER BY c.created_at ASC, c.comment_id ASC
  ");
  $stmt->execute([
    ':task_id' => $task_id,
    ':hotel_id' => $hotel_id,
  ]);
  $events = [];
  while ($e = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $events[] = [
      'comment_id' => (int)$e['comment_id'],
      'user_id' => (int)$e['user_id'],
      'user_name' => (string)($e['user_name'] ?? ''),
      'user_position' => (string)($e['user_position'] ?? ''),
      'user_department' => (string)($e['user_department'] ?? ''),
      'event_text' => (string)($e['event_text'] ?? ''),
      'created_at' => (string)($e['created_at'] ?? ''),
    ];
  }

  json_ok([
    'request' => $request,
    'events' => $events,
    'lang' => $lang,
  ]);
} catch (Throwable $e) {
  http_response_code(500);
  json_fail('Server error', 500, [
    'error' => $e->getMessage(),
    'file' => $e->getFile(),
    'line' => $e->getLine(),
  ]);
}
