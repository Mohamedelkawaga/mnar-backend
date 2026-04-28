<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth_required.php'; // guest_comments/auth_required.php
require_once __DIR__ . '/../../core/response.php';

// Only accept JSON
$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '', true);

if (!is_array($input)) {
  http_response_code(400);
  json_fail('Invalid JSON body');
}

try {
  // From token
  $hotel_id = (int)$auth_user['hotel_id'];
  $entered_by = (int)$auth_user['user_id'];

  // Required
  $room_id = (int)($input['room_id'] ?? 0);
  if ($room_id <= 0) {
    http_response_code(422);
    json_fail('Room is required');
  }

  // Optional
  $guest_name = trim((string)($input['guest_name'] ?? ''));
  $confirmation_id = trim((string)($input['confirmation_id'] ?? ''));
  $booking_source = trim((string)($input['booking_source'] ?? ''));
  $event_type = trim((string)($input['event_type'] ?? ''));
  $comment = trim((string)($input['comment'] ?? ''));

  // Answers: list of {question_id, rate}
  $answers = $input['answers'] ?? [];
  if (!is_array($answers)) $answers = [];

  // Filter answers: allow only 1..5
  $filtered = [];
  foreach ($answers as $a) {
    if (!is_array($a)) continue;
    $qid = (int)($a['question_id'] ?? 0);
    $rate = (int)($a['rate'] ?? 0);
    if ($qid <= 0) continue;
    if ($rate < 1 || $rate > 5) continue;
    $filtered[] = ['question_id' => $qid, 'rate' => $rate];
  }

  // Ensure room belongs to hotel (prevents cross-hotel injection)
  $check = $pdo->prepare("SELECT COUNT(*) FROM rooms WHERE room_id = :rid AND hotel_id = :hid");
  $check->execute([':rid' => $room_id, ':hid' => $hotel_id]);
  if ((int)$check->fetchColumn() <= 0) {
    http_response_code(403);
    json_fail('Invalid room for this hotel');
  }

  $pdo->beginTransaction();

  $stmt = $pdo->prepare("
    INSERT INTO GC_SURVEYS
      (GCS_HOTEL_ID, GCS_ROOM_ID, GCS_GUEST_NAME, GCS_CONFIRMATION_ID, GCS_BOOKING_SOURCE, GCS_EVENT_TYPE, GCS_ENTERED_BY, GCS_COMMENT)
    VALUES
      (:hotel, :room, :guest, :conf, :source, :event, :by, :comment)
  ");
  $stmt->execute([
    ':hotel'   => $hotel_id,
    ':room'    => $room_id,
    ':guest'   => ($guest_name === '' ? null : mb_substr($guest_name, 0, 150)),
    ':conf'    => ($confirmation_id === '' ? null : $confirmation_id),
    ':source'  => ($booking_source === '' ? null : $booking_source),
    ':event'   => ($event_type === '' ? null : $event_type),
    ':by'      => $entered_by,
    ':comment' => ($comment === '' ? null : $comment),
  ]);

  $survey_id = (int)$pdo->lastInsertId();

  $inserted = 0;
  if (count($filtered) > 0) {
    $ansStmt = $pdo->prepare("
      INSERT INTO GC_SURVEY_ANSWERS (GCA_SURVEY_ID, GCA_QUESTION_ID, GCA_RATE)
      VALUES (:sid, :qid, :rate)
    ");
    foreach ($filtered as $fa) {
      $ansStmt->execute([
        ':sid'  => $survey_id,
        ':qid'  => $fa['question_id'],
        ':rate' => $fa['rate'],
      ]);
      $inserted++;
    }
  }

  $pdo->commit();

  send_json(true, 'Survey saved', [
    'GCS_ID' => $survey_id,
    'inserted_answers' => $inserted,
  ], 201);

} catch (Throwable $e) {
  if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
  http_response_code(500);
  json_fail('Server error', ['error' => $e->getMessage()]);
}
