<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/_helpers.php';

$body = read_json_body();

$entity_type = normalize_task_type((string)($body['entity_type'] ?? $body['task_type'] ?? ''));
$entity_id = (int)($body['entity_id'] ?? $body['task_id'] ?? 0);
$assigned_to = (int)($body['assigned_to'] ?? 0);
$assignment_type = strtolower(trim((string)($body['assignment_type'] ?? '')));

if ($entity_type === '' || $entity_id <= 0 || $assigned_to <= 0 || $assignment_type === '') {
  http_response_code(400);
  json_fail('entity_type, entity_id, assigned_to, assignment_type are required');
}

$hotel_id = (int)($auth_user['hotel_id'] ?? 0);
$assigner_id = (int)($auth_user['user_id'] ?? 0);
$role = strtoupper((string)($auth_user['role'] ?? ''));

if ($hotel_id <= 0 || $assigner_id <= 0) {
  http_response_code(401);
  json_fail('Unauthorized');
}

try {
  $allowedTypes = parse_enum_values($pdo, 'assignments', 'assignment_type');
  if (!empty($allowedTypes) && !in_array($assignment_type, $allowedTypes, true)) {
    http_response_code(400);
    json_fail('Invalid assignment_type', ['allowed' => $allowedTypes]);
  }

  $taskDeps = resolve_task_departments($pdo, $hotel_id, $entity_type, $entity_id);
  if (empty($taskDeps)) {
    http_response_code(404);
    json_fail('Entity not found or entity_type not supported for department scoping');
  }

  $stmt = $pdo->prepare("
    SELECT user_id, is_active, role
    FROM users
    WHERE user_id = :u
      AND hotel_id = :h
    LIMIT 1
  ");
  $stmt->execute([
    ':u' => $assigned_to,
    ':h' => $hotel_id,
  ]);
  $u = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$u || (int)($u['is_active'] ?? 0) !== 1) {
    http_response_code(404);
    json_fail('Assigned user not found or inactive');
  }

  $taskIsAll = in_array(1, $taskDeps, true);

  if ($taskIsAll) {
    if (!in_array($role, ['MANAGER', 'GM'], true)) {
      http_response_code(403);
      json_fail('Only MANAGER/GM can assign ALL tasks');
    }

    $assigneeRole = strtoupper((string)($u['role'] ?? ''));
    if (!in_array($assigneeRole, ['MANAGER', 'GM'], true)) {
      http_response_code(403);
      json_fail('ALL tasks can be assigned to MANAGER/GM only');
    }
  }

  if ($role !== 'GM' && !$taskIsAll) {
    $myDeps = user_department_ids($pdo, $hotel_id, $assigner_id);
    $common1 = array_values(array_intersect($taskDeps, $myDeps));
    if (empty($common1)) {
      http_response_code(403);
      json_fail('You cannot assign tasks outside your department');
    }

    $assigneeDeps = user_department_ids($pdo, $hotel_id, $assigned_to);
    $common2 = array_values(array_intersect($taskDeps, $assigneeDeps));
    if (empty($common2)) {
      http_response_code(403);
      json_fail('Assigned user is not in the task department');
    }
  }

  $stmt = $pdo->prepare("
    INSERT INTO assignments
      (hotel_id, entity_type, entity_id, assigned_to, assignment_type, assigned_by, assigned_at)
    VALUES
      (:h, :et, :eid, :to, :atype, :by, NOW())
  ");
  $stmt->execute([
    ':h' => $hotel_id,
    ':et' => $entity_type,
    ':eid' => $entity_id,
    ':to' => $assigned_to,
    ':atype' => $assignment_type,
    ':by' => $assigner_id,
  ]);

  $assignment_id = (int)$pdo->lastInsertId();

  $stmt = $pdo->prepare("
    SELECT u.full_name, p.position_name
    FROM users u
    LEFT JOIN users_departments ud
      ON ud.user_id = u.user_id
     AND ud.hotel_id = :h
     AND ud.is_primary = 1
    LEFT JOIN positions p
      ON p.position_id = ud.position_id
    WHERE u.user_id = :u
      AND u.hotel_id = :h
    LIMIT 1
  ");
  $stmt->execute([
    ':u' => $assigned_to,
    ':h' => $hotel_id,
  ]);
  $assigneeRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

  $stmt->execute([
    ':u' => $assigner_id,
    ':h' => $hotel_id,
  ]);
  $assignerRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

  $toLabel = trim(
    (string)($assigneeRow['full_name'] ?? '')
    . (empty($assigneeRow['position_name']) ? '' : ' · ' . $assigneeRow['position_name'])
  );
  $byLabel = trim(
    (string)($assignerRow['full_name'] ?? '')
    . (empty($assignerRow['position_name']) ? '' : ' · ' . $assignerRow['position_name'])
  );
  $asLabel = $assignment_type;

  if ($toLabel === '') {
    $toLabel = 'User #' . $assigned_to;
  }

  if ($byLabel === '') {
    $byLabel = 'User #' . $assigner_id;
  }

  try {
    $notifTitle = 'New Assignment';
    $notifBody = "You have been assigned by {$byLabel} as {$asLabel}.";

    $notifStmt = $pdo->prepare("
      INSERT IGNORE INTO notifications
        (
          hotel_id,
          user_id,
          actor_user_id,
          entity_type,
          entity_id,
          title,
          body,
          is_read,
          created_at,
          updated_at,
          event_key,
          notif_type
        )
      VALUES
        (
          :hotel_id,
          :user_id,
          :actor_user_id,
          :entity_type,
          :entity_id,
          :title,
          :body,
          0,
          NOW(),
          NOW(),
          :event_key,
          'NEW_ASSIGNMENT'
        )
    ");
    $notifStmt->execute([
      ':hotel_id' => $hotel_id,
      ':user_id' => $assigned_to,
      ':actor_user_id' => $assigner_id,
      ':entity_type' => $entity_type,
      ':entity_id' => $entity_id,
      ':title' => $notifTitle,
      ':body' => $notifBody,
      ':event_key' => 'NEW_ASSIGNMENT:' . $entity_type . ':' . $entity_id . ':' . $assigned_to . ':' . $assignment_id,
    ]);
  } catch (Throwable $ignore) {
    // Never fail the assignment because notification insert failed.
  }

  try {
    $commentText = "Assigned to {$toLabel} by {$byLabel} as {$asLabel}";

    $stmt = $pdo->prepare("
      INSERT INTO comments
        (hotel_id, entity_type, entity_id,source_type,user_id, preset_key, comment_text, parent_id, created_at, is_deleted)
      VALUES
        (:h, :et, :eid,'MNAR_SYSTEM',:uid, NULL, :txt, NULL, NOW(), 0)
    ");
    $stmt->execute([
      ':h' => $hotel_id,
      ':et' => $entity_type,
      ':eid' => $entity_id,
      ':uid' => $assigner_id,
      ':txt' => $commentText,
    ]);
  } catch (Throwable $ignore) {
    // Never fail the assignment because comment logging failed.
  }

  json_ok([
    'assignment_id' => $assignment_id,
    'entity_type' => $entity_type,
    'entity_id' => $entity_id,
    'assigned_to' => $assigned_to,
    'assignment_type' => $assignment_type,
    'assigned_by' => $assigner_id,
  ], 'OK');

} catch (Throwable $e) {
  http_response_code(500);
  json_fail('Server error', ['error' => $e->getMessage()]);
}