<?php
declare(strict_types=1);

function read_json_body(): array {
  $raw = file_get_contents('php://input');
  $data = json_decode($raw, true);
  return is_array($data) ? $data : [];
}

function parse_enum_values(PDO $pdo, string $table, string $column, string $schema = null): array {
  $schema = $schema ?: $pdo->query('SELECT DATABASE()')->fetchColumn();

  $stmt = $pdo->prepare("
    SELECT COLUMN_TYPE
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = :s
      AND TABLE_NAME = :t
      AND COLUMN_NAME = :c
    LIMIT 1
  ");
  $stmt->execute([
    ':s' => $schema,
    ':t' => $table,
    ':c' => $column,
  ]);

  $type = (string)($stmt->fetchColumn() ?: '');
  if (stripos($type, 'enum(') !== 0) {
    return [];
  }

  preg_match_all("/'((?:\\\\'|[^'])*)'/", $type, $m);

  $vals = [];
  foreach ($m[1] as $v) {
    $vals[] = str_replace("\\'", "'", $v);
  }

  return $vals;
}

function require_manager_role(array $auth_user): void {
  $role = strtoupper((string)($auth_user['role'] ?? ''));
  $allowed = ['MANAGER', 'GM', 'HOTEL_ADMIN'];

  if (!in_array($role, $allowed, true)) {
    http_response_code(403);
    json_fail('Permission denied');
  }
}

/**
 * Normalize any incoming entity type to the unified canonical MAIN entity value
 * used across assignments/comments/notifications/acknowledgements.
 *
 * Canonical values:
 * GUEST_REQUEST
 * HANDOVER
 * INTERNAL_REQUEST
 * MANAGER_INSTRUCTION
 * DEPARTMENT_INSTRUCTION
 * DISTRIBUTING_SHIFT
 * GUEST_SURVEY
 * GUEST_COMPLAINT
 * DAILY_REPORT
 */
function normalize_task_type(string $task_type): string {
  $t = strtoupper(trim($task_type));
  $t = str_replace([' ', '-'], '_', $t);

  if ($t === 'REQUEST' || $t === 'GUEST' || $t === 'GUESTREQUEST' || $t === 'GUEST_REQUEST') {
    return 'GUEST_REQUEST';
  }

  if (
    $t === 'HANDOVER' ||
    $t === 'HANDOVER_TASK' ||
    $t === 'HANDOVER_TASKS' ||
    $t === 'HANDOVERTASK' ||
    $t === 'HANDOVERTASKS'
  ) {
    return 'HANDOVER';
  }

  if ($t === 'INTERNAL' || $t === 'INTERNALREQUEST' || $t === 'INTERNAL_REQUEST') {
    return 'INTERNAL_REQUEST';
  }

  if (
    $t === 'MANAGERINSTRUCTION' ||
    $t === 'MANAGER_INSTRUCTION' ||
    $t === 'MANAGER_INSTRUCTIONS'
  ) {
    return 'MANAGER_INSTRUCTION';
  }

  if (
    $t === 'DEPARTMENTINSTRUCTION' ||
    $t === 'DEPARTMENT_INSTRUCTION' ||
    $t === 'DEPARTMENT_INSTRUCTIONS'
  ) {
    return 'DEPARTMENT_INSTRUCTION';
  }

  if (
    $t === 'DISTRIBUTINGSHIFT' ||
    $t === 'DISTRIBUTING_SHIFT' ||
    $t === 'DISTRIBUTING_SHIFTS'
  ) {
    return 'DISTRIBUTING_SHIFT';
  }

  if (
    $t === 'GUESTSURVEY' ||
    $t === 'GUEST_SURVEY' ||
    $t === 'GUEST_SURVEYS' ||
    $t === 'GUESTSURVEYS'
  ) {
    return 'GUEST_SURVEY';
  }

  if (
    $t === 'GUESTCOMPLAINT' ||
    $t === 'GUEST_COMPLAINT' ||
    $t === 'GUEST_COMPLAINTS'
  ) {
    return 'GUEST_COMPLAINT';
  }

  if (
    $t === 'DAILYREPORT' ||
    $t === 'DAILY_REPORT' ||
    $t === 'DAILY_REPORTS' ||
    $t === 'DAILYREPORTS'
  ) {
    return 'DAILY_REPORT';
  }

  return $t;
}

/**
 * entity_type is already the main entity everywhere now.
 */
function task_type_to_comment_entity_type(string $task_type): string {
  return normalize_task_type($task_type);
}

/**
 * dep_id = 1 means ALL (Global).
 * For entity types that have no department relation, return [1].
 */
function resolve_task_departments(PDO $pdo, int $hotel_id, string $task_type, int $task_id): array {
  $task_type_u = normalize_task_type($task_type);

  if ($task_type_u === 'GUEST_REQUEST') {
    $stmt = $pdo->prepare("
      SELECT dep_id
      FROM guest_requests
      WHERE hotel_id = :h
        AND req_id = :id
      LIMIT 1
    ");
    $stmt->execute([
      ':h'  => $hotel_id,
      ':id' => $task_id,
    ]);

    $dep = $stmt->fetchColumn();
    return ($dep !== false && $dep !== null && $dep !== '') ? [(int)$dep] : [];
  }

  if ($task_type_u === 'HANDOVER') {
    $stmt = $pdo->prepare("
      SELECT dep_id
      FROM handover_tasks
      WHERE hotel_id = :h
        AND task_id = :id
      LIMIT 1
    ");
    $stmt->execute([
      ':h'  => $hotel_id,
      ':id' => $task_id,
    ]);

    $dep = $stmt->fetchColumn();
    return ($dep !== false && $dep !== null && $dep !== '') ? [(int)$dep] : [];
  }

  if ($task_type_u === 'INTERNAL_REQUEST') {
    $stmt = $pdo->prepare("
      SELECT ird.dep_id
      FROM internal_request_departments ird
      INNER JOIN internal_requests ir
        ON ir.ir_id = ird.ir_id
      WHERE ir.hotel_id = :h
        AND ird.ir_id = :id
    ");
    $stmt->execute([
      ':h'  => $hotel_id,
      ':id' => $task_id,
    ]);

    $deps = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $deps[] = (int)$r['dep_id'];
    }

    return $deps;
  }

  if ($task_type_u === 'DEPARTMENT_INSTRUCTION') {
    $stmt = $pdo->prepare("
      SELECT target_dep_id
      FROM instructions_for_departments
      WHERE hotel_id = :h
        AND instr_d_id = :id
      LIMIT 1
    ");
    $stmt->execute([
      ':h'  => $hotel_id,
      ':id' => $task_id,
    ]);

    $dep = $stmt->fetchColumn();
    return ($dep !== false && $dep !== null && $dep !== '') ? [(int)$dep] : [];
  }

  if ($task_type_u === 'GUEST_COMPLAINT') {
    $stmt = $pdo->prepare("
      SELECT dep_id
      FROM guest_complaint
      WHERE hotel_id = :h
        AND complaint_id = :id
      LIMIT 1
    ");
    $stmt->execute([
      ':h'  => $hotel_id,
      ':id' => $task_id,
    ]);

    $dep = $stmt->fetchColumn();
    return ($dep !== false && $dep !== null && $dep !== '') ? [(int)$dep] : [];
  }

  /**
   * Global types => dep_id = 1 (ALL)
   * - MANAGER_INSTRUCTION
   * - GUEST_SURVEY
   * - DISTRIBUTING_SHIFT
   * - DAILY_REPORT
   */
  if (
    $task_type_u === 'MANAGER_INSTRUCTION' ||
    $task_type_u === 'GUEST_SURVEY' ||
    $task_type_u === 'DISTRIBUTING_SHIFT' ||
    $task_type_u === 'DAILY_REPORT'
  ) {
    return [1];
  }

  return [];
}

function user_department_ids(PDO $pdo, int $hotel_id, int $user_id): array {
  $stmt = $pdo->prepare("
    SELECT dep_id
    FROM users_departments
    WHERE hotel_id = :h
      AND user_id = :u
  ");
  $stmt->execute([
    ':h' => $hotel_id,
    ':u' => $user_id,
  ]);

  $deps = [];
  while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $deps[] = (int)$r['dep_id'];
  }

  return $deps;
}