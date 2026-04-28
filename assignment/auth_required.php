<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';

/**
 * Returns:
 *  - $auth_user (array): user_id, hotel_id, role
 *  - $auth_token_hash (string)
 *
 * Also enforces hotel subscription gate (same behavior as main_gate.php)
 * so that mobile can decide redirect/clear_session consistently.
 */

function get_authorization_header(): string {
  // Apache
  if (function_exists('apache_request_headers')) {
    $headers = apache_request_headers();
    foreach ($headers as $k => $v) {
      if (strtolower($k) === 'authorization') return (string)$v;
    }
  }
  // Nginx/FPM
  if (isset($_SERVER['HTTP_AUTHORIZATION'])) return (string)$_SERVER['HTTP_AUTHORIZATION'];
  if (isset($_SERVER['Authorization'])) return (string)$_SERVER['Authorization'];
  return '';
}

function _hotel_gate_or_fail(PDO $pdo, int $hotel_id): void {
  // MNAR PLATFORM (hotel_id = 1) is always allowed
  if ($hotel_id === 1) return;

  $stmt = $pdo->prepare("
    SELECT hotel_id, is_active, expires_at
    FROM hotels
    WHERE hotel_id = ?
    LIMIT 1
  ");
  $stmt->execute([$hotel_id]);
  $hotel = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$hotel) {
    http_response_code(403);
    json_fail("Hotel not found. Please contact support.", [
      "error_code" => "HOTEL_NOT_FOUND",
      "hotel_id" => $hotel_id,
      "clear_session" => true,
      "redirect" => "SUPPORT",
    ]);
  }

  $is_active = isset($hotel['is_active']) ? (int)$hotel['is_active'] : 0;
  $expires_at = $hotel['expires_at'] ?? null;

  if ($is_active !== 1) {
    http_response_code(403);
    json_fail("Hotel is inactive. Please contact support.", [
      "error_code" => "HOTEL_INACTIVE",
      "hotel_id" => $hotel_id,
      "clear_session" => true,
      "redirect" => "SUPPORT",
    ]);
  }

  if (!empty($expires_at)) {
    $exp_ts = strtotime((string)$expires_at);
    if ($exp_ts !== false && $exp_ts < time()) {
      http_response_code(403);
      json_fail("Hotel subscription expired. Please contact support.", [
        "error_code" => "HOTEL_EXPIRED",
        "hotel_id" => $hotel_id,
        "expires_at" => (string)$expires_at,
        "clear_session" => true,
        "redirect" => "SUPPORT",
      ]);
    }
  }
}

$authHeader = trim(get_authorization_header());
if ($authHeader === '' || stripos($authHeader, 'Bearer ') !== 0) {
  http_response_code(401);
  json_fail('Missing Authorization Bearer token');
}

$token = trim(substr($authHeader, 7));
if ($token === '') {
  http_response_code(401);
  json_fail('Empty token');
}

$auth_token_hash = hash('sha256', $token);

try {
  $stmt = $pdo->prepare("
    SELECT t.user_id, u.hotel_id, u.role, t.expires_at, t.revoked_at
    FROM auth_tokens t
    JOIN users u ON u.user_id = t.user_id
    WHERE t.token_hash = :th
    LIMIT 1
  ");
  $stmt->execute([':th' => $auth_token_hash]);
  $row = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$row) {
    http_response_code(401);
    json_fail('Invalid token');
  }

  if (!empty($row['revoked_at'])) {
    http_response_code(401);
    json_fail('Token revoked');
  }

  $expires = $row['expires_at'] ?? null;
  if ($expires && strtotime((string)$expires) !== false && strtotime((string)$expires) < time()) {
    http_response_code(401);
    json_fail('Token expired');
  }

  $auth_user = [
    'user_id'  => (int)$row['user_id'],
    'hotel_id' => (int)$row['hotel_id'],
    'role'     => (string)$row['role'],
  ];

  // ✅ Hotel gate (same responses as main_gate.php)
  _hotel_gate_or_fail($pdo, (int)$auth_user['hotel_id']);

} catch (Throwable $e) {
  http_response_code(500);
  json_fail('Auth server error', ['error' => $e->getMessage()]);
}
