<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/auth_required.php';
require_once __DIR__ . '/../../core/response.php';

ini_set('display_errors', '0');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        json_fail('Method not allowed');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        http_response_code(400);
        json_fail('Invalid JSON data');
    }

    $executor_user_id = (int)($auth_user['user_id'] ?? 0);
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);

    $target_user_id = (int)($data['target_user_id'] ?? 0);
    $position_id = (int)($data['position_id'] ?? 0);

    $feedback = isset($data['feedback']) ? trim((string)$data['feedback']) : null;
    $hotel_evaluation = array_key_exists('hotel_evaluation', $data) ? (int)$data['hotel_evaluation'] : null;

    // Support: last_salary (correct) + last_salery (typo in some requests)
    $last_salary = null;
    if (array_key_exists('last_salary', $data)) {
        $last_salary = (float)$data['last_salary'];
    } elseif (array_key_exists('last_salery', $data)) {
        $last_salary = (float)$data['last_salery'];
    }

    if ($executor_user_id <= 0) {
        http_response_code(401);
        json_fail('Executor user_id is required');
    }
    if ($hotel_id <= 0) {
        http_response_code(401);
        json_fail('Hotel ID is required');
    }
    if ($target_user_id <= 0) {
        http_response_code(400);
        json_fail('Target user ID is required');
    }
    if ($position_id <= 0) {
        http_response_code(400);
        json_fail('position_id is required');
    }

    // Permissions: HOTEL_ADMIN only
    $stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$executor_user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) {
        http_response_code(401);
        json_fail('Executor user not found in this hotel');
    }
    if (($executor['role'] ?? '') !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN can deactivate users');
    }

    // Target must exist and belong to same hotel BEFORE we null it
    $stmt = $pdo->prepare("SELECT user_id, is_active, full_name, hotel_id FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$target_user_id, $hotel_id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$target) {
        http_response_code(404);
        json_fail('Target user not found in this hotel');
    }

    // Prevent self-deactivation
    if ($executor_user_id === $target_user_id) {
        http_response_code(400);
        json_fail('You cannot deactivate your own account');
    }

    // If already inactive, return ok (no duplicate event)
    if ((int)$target['is_active'] === 0) {
        json_ok([
            'message' => 'User is already inactive',
            'data' => [
                'hotel_id' => $hotel_id,
                'target_user_id' => $target_user_id,
                'is_active' => 0,
            ],
        ]);
    }

    $pdo->beginTransaction();

    // 1) Update users: set is_active=0 and hotel_id=NULL
    $stmt = $pdo->prepare("
        UPDATE users
        SET
            is_active = 0,
            hotel_id = NULL,
            updated_at = NOW(),
            updated_by = :updated_by
        WHERE user_id = :user_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");

    $stmt->execute([
        ':updated_by' => $executor_user_id,
        ':user_id' => $target_user_id,
        ':hotel_id' => $hotel_id,
    ]);

    // Ensure update happened
    if ($stmt->rowCount() < 1) {
        $pdo->rollBack();
        http_response_code(409);
        json_fail('No rows updated (user may not belong to this hotel)');
    }

    // 2) Insert event into users_transportations
    $event_state = 'DEACTIVATED';

    $stmt = $pdo->prepare("
        INSERT INTO users_transportations
            (user_id, hotel_id, position_id, event_state, feedback, hotel_evaluation, last_salary, created_by)
        VALUES
            (:user_id, :hotel_id, :position_id, :event_state, :feedback, :hotel_evaluation, :last_salary, :created_by)
    ");

    $stmt->execute([
        ':user_id' => $target_user_id,
        ':hotel_id' => $hotel_id,
        ':position_id' => $position_id,
        ':event_state' => $event_state,
        ':feedback' => ($feedback !== null && $feedback !== '') ? $feedback : null,
        ':hotel_evaluation' => $hotel_evaluation,
        ':last_salary' => $last_salary,
        ':created_by' => $executor_user_id,
    ]);

    $pdo->commit();

    json_ok([
        'message' => 'User deactivated successfully',
        'data' => [
            'hotel_id' => $hotel_id,
            'executor_user_id' => $executor_user_id,
            'target_user_id' => $target_user_id,
            'position_id' => $position_id,
            'event_state' => $event_state,
            'hotel_evaluation' => $hotel_evaluation,
            'last_salary' => $last_salary,
            'feedback' => $feedback,
            'is_active' => 0,
        ],
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}