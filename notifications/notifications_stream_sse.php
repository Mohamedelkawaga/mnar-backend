<?php

// declare(strict_types=1);

// // -----------------------------------------------------------------------------
// // ✅ SSE needs Bearer token on Desktop/Mobile, but Web EventSource can't send headers.
// // So we accept ?token=... ONLY for this SSE endpoint by injecting it into HTTP_AUTHORIZATION
// // before including auth_required.php.
// // -----------------------------------------------------------------------------

// function _get_authorization_header_raw(): string {
//   if (function_exists('apache_request_headers')) {
//     $headers = apache_request_headers();
//     foreach ($headers as $k => $v) {
//       if (strtolower($k) === 'authorization') return (string)$v;
//     }
//   }
//   if (isset($_SERVER['HTTP_AUTHORIZATION'])) return (string)$_SERVER['HTTP_AUTHORIZATION'];
//   if (isset($_SERVER['Authorization'])) return (string)$_SERVER['Authorization'];
//   return '';
// }

// $authHeaderRaw = trim(_get_authorization_header_raw());
// if ($authHeaderRaw === '' || stripos($authHeaderRaw, 'Bearer ') !== 0) {
//   $qToken = trim((string)($_GET['token'] ?? ''));
//   if ($qToken !== '') {
//     // inject for auth_required.php
//     $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $qToken;
//   }
// }

// // ✅ Auth (will set JSON header internally; we'll override to SSE after success)
// require_once __DIR__ . '/../core/connect.php';
// require_once __DIR__ . '/../core/auth_required.php';

// // -----------------------------------------------------------------------------
// // ✅ Now force SSE headers AFTER auth_required.php (overrides JSON content-type)
// // -----------------------------------------------------------------------------
// header('Content-Type: text/event-stream; charset=utf-8');
// header('Cache-Control: no-cache, no-store, must-revalidate');
// header('Pragma: no-cache');
// header('Connection: keep-alive');

// // prevent buffering as much as possible
// @ini_set('zlib.output_compression', '0');
// @ini_set('output_buffering', '0');
// @ini_set('implicit_flush', '1');
// while (ob_get_level() > 0) { @ob_end_flush(); }
// @ob_implicit_flush(true);

// // ---- helpers ----
// function sse_send(string $event, string $data, ?int $id = null): void {
//   if ($id !== null) echo "id: {$id}\n";
//   echo "event: {$event}\n";

//   $lines = preg_split("/\r\n|\n|\r/", $data) ?: [];
//   foreach ($lines as $line) echo "data: {$line}\n";

//   echo "\n";
//   @flush();
// }

// function sse_comment(string $text): void {
//   echo ": {$text}\n\n";
//   @flush();
// }

// function get_last_event_id(): int {
//   $hdr = $_SERVER['HTTP_LAST_EVENT_ID'] ?? '';
//   if ($hdr !== '' && is_numeric($hdr)) return (int)$hdr;

//   $after = $_GET['after_id'] ?? '';
//   if ($after !== '' && is_numeric($after)) return (int)$after;

//   return 0;
// }

// try {
//   $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
//   $user_id  = (int)($auth_user['user_id'] ?? 0);

//   if ($hotel_id <= 0 || $user_id <= 0) {
//     // auth_required normally prevents this, but keep safe
//     sse_send('error', json_encode(['message' => 'Unauthorized'], JSON_UNESCAPED_UNICODE), null);
//     exit;
//   }

//   $last_id = get_last_event_id();
//   if ($last_id < 0) $last_id = 0;

//   // policies
//   $batch_limit    = 20;
//   $poll_sleep_ms  = 800;
//   $heartbeat_secs = 25;
//   $max_conn_secs  = 240;

//   $started_at     = time();
//   $last_heartbeat = time();

//   // optional hello
//   sse_send('hello', json_encode([
//     'hotel_id' => $hotel_id,
//     'user_id'  => $user_id,
//     'after_id' => $last_id,
//     'ts'       => date('Y-m-d H:i:s'),
//   ], JSON_UNESCAPED_UNICODE), null);

//   $sql = "
//     SELECT
//       notif_id,
//       hotel_id,
//       user_id,
//       actor_user_id,
//       entity_type,
//       entity_id,
//       is_read,
//       created_at,
//       updated_at,
//       event_key,
//       notif_type
//     FROM notifications
//     WHERE hotel_id = :hotel
//       AND user_id  = :user
//       AND notif_id > :last
//     ORDER BY notif_id ASC
//     LIMIT {$batch_limit}
//   ";
//   $st = $pdo->prepare($sql);

//   while (true) {
//     if (connection_aborted()) break;

//     if ((time() - $started_at) >= $max_conn_secs) {
//       sse_send('bye', json_encode(['reason' => 'max_connection_time'], JSON_UNESCAPED_UNICODE), null);
//       break;
//     }

//     if ((time() - $last_heartbeat) >= $heartbeat_secs) {
//       sse_comment('ping');
//       $last_heartbeat = time();
//     }

//     $st->bindValue(':hotel', $hotel_id, PDO::PARAM_INT);
//     $st->bindValue(':user',  $user_id,  PDO::PARAM_INT);
//     $st->bindValue(':last',  $last_id,  PDO::PARAM_INT);
//     $st->execute();

//     $rows = $st->fetchAll(PDO::FETCH_ASSOC);

//     if (!empty($rows)) {
//       foreach ($rows as $r) {
//         $nid = (int)$r['notif_id'];
//         if ($nid > $last_id) $last_id = $nid;

//         $payload = [
//           'notif_id'      => $nid,
//           'hotel_id'      => (int)$r['hotel_id'],
//           'user_id'       => (int)$r['user_id'],
//           'actor_user_id' => ($r['actor_user_id'] !== null) ? (int)$r['actor_user_id'] : null,
//           'entity_type'   => (string)$r['entity_type'],
//           'entity_id'     => (int)$r['entity_id'],
//           'notif_type'    => ($r['notif_type'] !== null) ? (string)$r['notif_type'] : null,
//           'event_key'     => ($r['event_key'] !== null) ? (string)$r['event_key'] : null,
//           'is_read'       => (int)$r['is_read'],
//           'created_at'    => (string)$r['created_at'],
//           'updated_at'    => ($r['updated_at'] !== null) ? (string)$r['updated_at'] : null,
//         ];

//         sse_send('notification', json_encode($payload, JSON_UNESCAPED_UNICODE), $nid);
//       }
//     } else {
//       usleep($poll_sleep_ms * 1000);
//     }
//   }

// } catch (Throwable $e) {
//   sse_send('error', json_encode(['message' => $e->getMessage()], JSON_UNESCAPED_UNICODE), null);
//   exit;
// }


declare(strict_types=1);

// -----------------------------------------------------------------------------
// ✅ SSE needs Bearer token on Desktop/Mobile, but Web EventSource can't send headers.
// So we accept ?token=... ONLY for this SSE endpoint by injecting it into HTTP_AUTHORIZATION
// before including auth_required.php.
// -----------------------------------------------------------------------------

function _get_authorization_header_raw(): string {
  if (function_exists('apache_request_headers')) {
    $headers = apache_request_headers();
    foreach ($headers as $k => $v) {
      if (strtolower($k) === 'authorization') return (string)$v;
    }
  }
  if (isset($_SERVER['HTTP_AUTHORIZATION'])) return (string)$_SERVER['HTTP_AUTHORIZATION'];
  if (isset($_SERVER['Authorization'])) return (string)$_SERVER['Authorization'];
  return '';
}

$authHeaderRaw = trim(_get_authorization_header_raw());
if ($authHeaderRaw === '' || stripos($authHeaderRaw, 'Bearer ') !== 0) {
  $qToken = trim((string)($_GET['token'] ?? ''));
  if ($qToken !== '') {
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $qToken;
  }
}

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/auth_required.php';

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');

@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', '0');
@ini_set('implicit_flush', '1');
while (ob_get_level() > 0) { @ob_end_flush(); }
@ob_implicit_flush(true);

function sse_send(string $event, string $data, ?int $id = null): void {
  if ($id !== null) echo "id: {$id}\n";
  echo "event: {$event}\n";

  $lines = preg_split("/\r\n|\n|\r/", $data) ?: [];
  foreach ($lines as $line) echo "data: {$line}\n";

  echo "\n";
  @flush();
}

function sse_comment(string $text): void {
  echo ": {$text}\n\n";
  @flush();
}

function check_db_connection($pdo): bool {
    try {
        $pdo->query('SELECT 1');
        return true;
    } catch (Exception $e) {
        return false;
    }
}

function get_last_event_id(): int {
  $hdr = $_SERVER['HTTP_LAST_EVENT_ID'] ?? '';
  if ($hdr !== '' && is_numeric($hdr)) return (int)$hdr;

  $after = $_GET['after_id'] ?? '';
  if ($after !== '' && is_numeric($after)) return (int)$after;

  return 0;
}

try {
  $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
  $user_id  = (int)($auth_user['user_id'] ?? 0);

  if ($hotel_id <= 0 || $user_id <= 0) {
    sse_send('error', json_encode(['message' => 'Unauthorized', 'reconnect' => false], JSON_UNESCAPED_UNICODE), null);
    exit;
  }

  $last_id = get_last_event_id();
  if ($last_id < 0) $last_id = 0;

  $batch_limit    = 20;
  $poll_sleep_ms  = 800;
  $heartbeat_secs = 20;
  $max_conn_secs  = 300;
  $db_check_interval = 30;

  $started_at     = time();
  $last_heartbeat = time();
  $last_db_check  = time();
  $empty_loops    = 0;

  sse_send('hello', json_encode([
    'hotel_id' => $hotel_id,
    'user_id'  => $user_id,
    'after_id' => $last_id,
    'ts'       => date('Y-m-d H:i:s'),
    'server_time' => time()
  ], JSON_UNESCAPED_UNICODE), null);

  $sql = "
    SELECT
      notif_id,
      hotel_id,
      user_id,
      actor_user_id,
      entity_type,
      entity_id,
      is_read,
      created_at,
      updated_at,
      event_key,
      notif_type
    FROM notifications
    WHERE hotel_id = :hotel
      AND user_id  = :user
      AND notif_id > :last
    ORDER BY notif_id ASC
    LIMIT {$batch_limit}
  ";
  $st = $pdo->prepare($sql);

  while (true) {
    if (connection_aborted() || connection_status() != CONNECTION_NORMAL) {
        break;
    }

    if ((time() - $started_at) >= $max_conn_secs) {
      sse_send('bye', json_encode([
        'reason' => 'max_connection_time',
        'reconnect' => true,
        'reconnect_delay' => 1
      ], JSON_UNESCAPED_UNICODE), null);
      break;
    }

    if ((time() - $last_db_check) >= $db_check_interval) {
        if (!check_db_connection($pdo)) {
            sse_send('error', json_encode([
                'message' => 'Database connection lost',
                'reconnect' => true,
                'reconnect_delay' => 2
            ], JSON_UNESCAPED_UNICODE), null);
            break;
        }
        $last_db_check = time();
    }

    if ((time() - $last_heartbeat) >= $heartbeat_secs) {
      sse_comment('ping');
      $last_heartbeat = time();
    }

    $st->bindValue(':hotel', $hotel_id, PDO::PARAM_INT);
    $st->bindValue(':user',  $user_id,  PDO::PARAM_INT);
    $st->bindValue(':last',  $last_id,  PDO::PARAM_INT);
    $st->execute();

    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($rows)) {
      $empty_loops = 0;
      foreach ($rows as $r) {
        $nid = (int)$r['notif_id'];
        if ($nid > $last_id) $last_id = $nid;

        $payload = [
          'notif_id'      => $nid,
          'hotel_id'      => (int)$r['hotel_id'],
          'user_id'       => (int)$r['user_id'],
          'actor_user_id' => ($r['actor_user_id'] !== null) ? (int)$r['actor_user_id'] : null,
          'entity_type'   => (string)$r['entity_type'],
          'entity_id'     => (int)$r['entity_id'],
          'notif_type'    => ($r['notif_type'] !== null) ? (string)$r['notif_type'] : null,
          'event_key'     => ($r['event_key'] !== null) ? (string)$r['event_key'] : null,
          'is_read'       => (int)$r['is_read'],
          'created_at'    => (string)$r['created_at'],
          'updated_at'    => ($r['updated_at'] !== null) ? (string)$r['updated_at'] : null,
          'timestamp'     => time()
        ];

        sse_send('notification', json_encode($payload, JSON_UNESCAPED_UNICODE), $nid);
      }
    } else {
      $empty_loops++;
      $sleep_time = ($empty_loops > 15) ? $poll_sleep_ms * 2 : $poll_sleep_ms;
      usleep($sleep_time * 1000);
    }

    if (ob_get_level() > 0) ob_flush();
    flush();
  }

} catch (Throwable $e) {
  error_log("SSE Error for user {$user_id}: " . $e->getMessage());
  sse_send('error', json_encode([
    'message' => $e->getMessage(),
    'reconnect' => true,
    'reconnect_delay' => 3
  ], JSON_UNESCAPED_UNICODE), null);
  exit;
}