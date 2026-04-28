<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('html_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

ob_start();

function _json_out(array $payload): void {
  if (ob_get_level() > 0) {
    ob_end_clean();
  }
  echo json_encode($payload, JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  // ---------------------------------------------------------------------------
  // Laragon/Apache: Authorization header may not appear in HTTP_AUTHORIZATION
  // Local shim ONLY (safe + professional)
  // ---------------------------------------------------------------------------
  $authHeader = '';

  if (function_exists('getallheaders')) {
    $h = getallheaders();
    if (is_array($h)) {
      foreach ($h as $k => $v) {
        if (strtolower((string)$k) === 'authorization') {
          $authHeader = trim((string)$v);
          break;
        }
      }
    }
  }

  if ($authHeader !== '') {
    if (empty($_SERVER['HTTP_AUTHORIZATION'])) {
      $_SERVER['HTTP_AUTHORIZATION'] = $authHeader;
    }
    if (empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
      $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = $authHeader;
    }
  }

  // ---------------------------------------------------------------------------
  // Project standard includes (as you confirmed)
  // ---------------------------------------------------------------------------
  require_once __DIR__ . '/../../core/connect.php';
  require_once __DIR__ . '/../../core/response.php';
  require_once __DIR__ . '/../../core/auth_required.php'; 

  // ---------------------------------------------------------------------------
  // Read input
  // ---------------------------------------------------------------------------
  $raw = file_get_contents('php://input');
  $body = json_decode($raw, true);
  if (!is_array($body)) $body = [];

  $dep_id = (int)($body['dep_id'] ?? 0);
  if ($dep_id <= 0) {
    _json_out(['success' => false, 'message' => 'dep_id is required', 'debug' => 422]);
  }

  // ---------------------------------------------------------------------------
  // Auth context from auth_required.php
  // IMPORTANT: auth_required.php defines $auth_user array
  // ---------------------------------------------------------------------------
  $hotel_id = 0;
  $user_id  = 0;

  if (isset($auth_user) && is_array($auth_user)) {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);
  }

  if ($hotel_id <= 0 || $user_id <= 0) {
    _json_out(['success' => false, 'message' => 'Permission denied', 'debug' => 403]);
  }

  // ---------------------------------------------------------------------------
  // Time window: current month
  // ---------------------------------------------------------------------------
  $now = new DateTime('now');
  $monthStart = (new DateTime('first day of this month 00:00:00'))->format('Y-m-d H:i:s');
  $monthEnd   = (new DateTime('last day of this month 23:59:59'))->format('Y-m-d H:i:s');
  $nowStr     = $now->format('Y-m-d H:i:s');

  // DONE this month
  $stmtDone = $pdo->prepare("
    SELECT COUNT(*) AS c
    FROM handover_tasks
    WHERE hotel_id = :hotel_id
      AND dep_id = :dep_id
      AND status = 'DONE'
      AND done_at IS NOT NULL
      AND done_at BETWEEN :month_start AND :month_end
  ");
  $stmtDone->execute([
    ':hotel_id' => $hotel_id,
    ':dep_id' => $dep_id,
    ':month_start' => $monthStart,
    ':month_end' => $monthEnd,
  ]);
  $doneThisMonth = (int)($stmtDone->fetchColumn() ?? 0);

  // OPEN due now
  $stmtDue = $pdo->prepare("
    SELECT COUNT(*) AS c
    FROM handover_tasks
    WHERE hotel_id = :hotel_id
      AND dep_id = :dep_id
      AND status = 'OPEN'
      AND notify_at <= :now
  ");
  $stmtDue->execute([
    ':hotel_id' => $hotel_id,
    ':dep_id' => $dep_id,
    ':now' => $nowStr,
  ]);
  $openDueNow = (int)($stmtDue->fetchColumn() ?? 0);

  // OPEN not due yet
  $stmtNotDue = $pdo->prepare("
    SELECT COUNT(*) AS c
    FROM handover_tasks
    WHERE hotel_id = :hotel_id
      AND dep_id = :dep_id
      AND status = 'OPEN'
      AND notify_at > :now
  ");
  $stmtNotDue->execute([
    ':hotel_id' => $hotel_id,
    ':dep_id' => $dep_id,
    ':now' => $nowStr,
  ]);
  $openNotDueYet = (int)($stmtNotDue->fetchColumn() ?? 0);

  // ---------------------------------------------------------------------------
  // Official response format
  // ---------------------------------------------------------------------------
  _json_out([
    'success' => true,
    'message' => 'OK',
    'data' => [
      'report' => [
        'report_key' => 'handover_quick_stats',
        'dep_id' => $dep_id,
        'month_start' => $monthStart,
        'month_end' => $monthEnd,
        'generated_at' => $nowStr,
      ],
      'stats' => [
        'done_this_month' => $doneThisMonth,
        'open_due_now' => $openDueNow,
        'open_not_due_yet' => $openNotDueYet,
      ],
    ],
  ]);

} catch (Throwable $e) {
  _json_out(['success' => false, 'message' => $e->getMessage(), 'debug' => 500]);
}
