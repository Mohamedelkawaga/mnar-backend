<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';

ini_set('display_errors', '0');

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
  http_response_code(400);
  json_fail('Invalid JSON body');
}

$username = trim((string)($input['username'] ?? ''));
$password = (string)($input['password'] ?? '');
$device_name = trim((string)($input['device_name'] ?? ''));

if ($username === '' || $password === '') {
  http_response_code(400);
  json_fail('Username and password are required');
}

try {

  $stmt = $pdo->prepare("
    SELECT user_id, full_name, username, role, hotel_id, is_active, shift_state, password_hash
    FROM users
    WHERE username = :u
    LIMIT 1
  ");
  $stmt->execute([':u' => $username]);
  $user = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$user) {
    http_response_code(401);
    json_fail('Invalid username or password');
  }


  if ((int)$user['is_active'] !== 1) {
    http_response_code(403);
    json_fail('Account is inactive');
  }


  if (!password_verify($password, (string)$user['password_hash'])) {
    http_response_code(401);
    json_fail('Invalid username or password');
  }


  $hotel_id = (int)$user['hotel_id'];

  $stmt = $pdo->prepare("
    SELECT hotel_id, hotel_name, is_active, expires_at, default_sla
    FROM hotels
    WHERE hotel_id = :hid
    LIMIT 1
  ");
  $stmt->execute([':hid' => $hotel_id]);
  $hotel = $stmt->fetch(PDO::FETCH_ASSOC);

  $expired = false;
  if (!$hotel) {
    $expired = true;
  } else {
    if ((int)$hotel['is_active'] !== 1) {
      $expired = true;
    } else {
      $expires_at = $hotel['expires_at'] ?? null;
      if ($expires_at !== null && $expires_at !== '' && strtotime((string)$expires_at) !== false) {
        if (strtotime((string)$expires_at) < time()) $expired = true;
      }
    }
  }

  if ($expired) {
    http_response_code(403);
    json_fail(
      'Hotel subscription expired. Please contact support.',
      [
        'error_code'    => 'HOTEL_EXPIRED',
        'hotel_id'      => $hotel_id,
        'expires_at'    => $hotel['expires_at'] ?? null,
        'clear_session' => true,
        'redirect'      => 'SUPPORT',
      ]
    );
  }


  $departments = [];
  $userPositionId = null;
  $userPositionName = null;

  try {
    $stmt = $pdo->prepare("
      SELECT
        ud.dep_id,
        ud.is_primary,
        d.dep_name,
        ud.position_id,
        p.position_name
      FROM users_departments ud
      LEFT JOIN departments d ON ud.dep_id = d.dep_id
      LEFT JOIN positions p ON ud.position_id = p.position_id
      WHERE ud.hotel_id = :hid AND ud.user_id = :uid
      ORDER BY ud.is_primary DESC, ud.dep_id ASC
    ");
    $stmt->execute([':hid' => $hotel_id, ':uid' => (int)$user['user_id']]);
    $departmentsResult = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($departmentsResult as $dept) {
      $positionId = isset($dept['position_id']) && $dept['position_id'] !== null
        ? (int)$dept['position_id']
        : null;

      $positionName = $dept['position_name'] ?? null;

      $departments[] = [
        'dep_id'        => (int)$dept['dep_id'],
        'dep_name'      => $dept['dep_name'] ?? null,
        'is_primary'    => (int)$dept['is_primary'],
        'position_id'   => $positionId,
        'position_name' => $positionName,
      ];


      if ($userPositionId === null && $positionId !== null && $positionId > 0) {
        $userPositionId = $positionId;
        $userPositionName = $positionName;
      }
    }
  } catch (Throwable $e) {

    $departments = [];
    $userPositionId = null;
    $userPositionName = null;
  }

 
  $token = bin2hex(random_bytes(32));          // 64 chars
  $tokenHash = hash('sha256', $token);         // 64 chars

  $expiresAt = (new DateTime('now'))->modify('+30 days')->format('Y-m-d H:i:s');

  try {
    $stmt = $pdo->prepare("
      INSERT INTO auth_tokens (user_id, token_hash, created_at, expires_at, revoked_at, device_name)
      VALUES (:uid, :th, NOW(), :exp, NULL, :dev)
    ");
    $stmt->execute([
      ':uid' => (int)$user['user_id'],
      ':th'  => $tokenHash,
      ':exp' => $expiresAt,
      ':dev' => ($device_name !== '' ? $device_name : null),
    ]);
  } catch (Throwable $e) {
  
    http_response_code(500);
    json_fail('Auth token error', ['error' => $e->getMessage()]);
  }

  json_ok([
    'user_id'          => (int)$user['user_id'],
    'full_name'        => (string)$user['full_name'],
    'username'         => (string)$user['username'],
    'role'             => (string)$user['role'],
    'hotel_id'         => $hotel_id,
    'hotel_name'       => (string)$hotel['hotel_name'],
    'default_sla'      => (int)$hotel['default_sla'],
    'departments'      => $departments,
    'shift_state'      => (string)($user['shift_state'] ?? 'out_shift'),
    'position_id'      => $userPositionId,
    'position_name'    => $userPositionName,

    'token'            => $token,
    'token_expires_at' => $expiresAt,
  ]);

} catch (Throwable $e) {
  http_response_code(500);
  json_fail('Server error', ['error' => $e->getMessage()]);
}