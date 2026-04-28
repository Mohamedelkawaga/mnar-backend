<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/main_gate.php';

try {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '[]', true);

    $question_id = isset($data['question_id']) ? (int)$data['question_id'] : 0;
    $is_active   = isset($data['is_active']) ? (int)$data['is_active'] : -1;

    if ($question_id <= 0 || ($is_active !== 0 && $is_active !== 1)) {
        send_json(false, 'question_id and is_active(0/1) are required', null, 400);
    }

    $stmt = $pdo->prepare("
        UPDATE GC_QUESTIONS
        SET GCQ_IS_ACTIVE = :act
        WHERE GCQ_ID = :id
    ");
    $stmt->execute([
        ':act' => $is_active,
        ':id'  => $question_id
    ]);

    if ($stmt->rowCount() === 0) {
        send_json(false, 'Question not found or no change', null, 404);
    }

    send_json(true, 'Question updated', [
        'GCQ_ID' => $question_id,
        'GCQ_IS_ACTIVE' => $is_active
    ]);

} catch (Throwable $e) {
    send_json(false, 'Server error', ['error' => $e->getMessage()], 500);
}
