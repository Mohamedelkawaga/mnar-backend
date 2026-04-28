<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/auth_required.php';
require_once __DIR__ . '/_helpers.php';

/**
 * GET /department_users.php?dep_id=3&q=ali
 * Returns users for dropdown ordered by position_id then full_name.
 * Format for UI: "Full Name . position"
 *
 * Special rule:
 * - dep_id = 1 means ALL
 *   -> return ONLY (MANAGER/GM) in the same hotel, de-duplicated.
 */

$hotel_id = (int)($auth_user['hotel_id'] ?? 0);
$dep_id   = (int)($_GET['dep_id'] ?? 0);
$q        = trim((string)($_GET['q'] ?? ''));

if ($hotel_id <= 0) {
  http_response_code(401);
  json_fail('Unauthorized');
}

if ($dep_id <= 0) {
  http_response_code(400);
  json_fail('dep_id is required');
}

$role = strtoupper((string)($auth_user['role'] ?? ''));

// Authorization
if ($dep_id === 1) {
  // ALL list is restricted to MANAGER/GM only
  if (!in_array($role, ['GM', 'MANAGER'], true)) {
    http_response_code(403);
    json_fail('Permission denied');
  }
} else {
  // Same-department only, except GM can see any
  if ($role !== 'GM') {
    $myDeps = user_department_ids($pdo, $hotel_id, (int)($auth_user['user_id'] ?? 0));
    if (!in_array($dep_id, $myDeps, true)) {
      http_response_code(403);
      json_fail('Permission denied');
    }
  }
}

$params = [':h' => $hotel_id];
$searchSql = '';
if ($q !== '') {
  $searchSql = " AND (u.full_name LIKE :q OR p.position_name LIKE :q) ";
  $params[':q'] = '%' . $q . '%';
}

try {
  if ($dep_id === 1) {
    // ALL: managers in the same hotel, regardless of department. No duplicates.
    $stmt = $pdo->prepare("
      SELECT
        u.user_id,
        u.full_name,
        udp.position_id,
        p.position_name,
        u.role
      FROM users u
      LEFT JOIN (
        SELECT user_id, MIN(position_id) AS position_id
        FROM users_departments
        WHERE hotel_id = :h
        GROUP BY user_id
      ) udp ON udp.user_id = u.user_id
      LEFT JOIN positions p ON p.position_id = udp.position_id
      WHERE u.hotel_id = :h
        AND u.is_active = 1
        AND UPPER(u.role) IN ('MANAGER','GM')
        {$searchSql}
      ORDER BY
        udp.position_id ASC,
        u.full_name ASC
    ");

    $stmt->execute($params);

  } else {
    // Department-scoped users, de-duplicated (user can appear once even if multiple rows exist).
    $params[':d'] = $dep_id;

    $stmt = $pdo->prepare("
      SELECT
        u.user_id,
        u.full_name,
        udm.position_id,
        p.position_name,
        u.role
      FROM users u
      JOIN (
        SELECT user_id, MIN(position_id) AS position_id
        FROM users_departments
        WHERE hotel_id = :h AND dep_id = :d
        GROUP BY user_id
      ) udm ON udm.user_id = u.user_id
      LEFT JOIN positions p ON p.position_id = udm.position_id
      WHERE u.hotel_id = :h
        AND u.is_active = 1
        AND UPPER(u.role) <> 'HOTEL_ADMIN'
        {$searchSql}
      ORDER BY
        udm.position_id ASC,
        u.full_name ASC
    ");

    $stmt->execute($params);
  }

  $rows = [];
  while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $full = (string)($r['full_name'] ?? '');
    $pos  = (string)($r['position_name'] ?? '');

    $rows[] = [
      'user_id' => (int)$r['user_id'],
      'full_name' => $full,
      'position_id' => isset($r['position_id']) ? (int)$r['position_id'] : null,
      'position_name' => $r['position_name'] ?? null,
      'role' => (string)($r['role'] ?? ''),
      'display' => trim($full) . ' . ' . trim($pos),
    ];
  }

  json_ok(['dep_id' => $dep_id, 'count' => count($rows), 'users' => $rows]);

} catch (Throwable $e) {
  http_response_code(500);
  json_fail('Server error', ['error' => $e->getMessage()]);
}
