<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/main_gate.php';

try {
    $data = json_decode(file_get_contents('php://input'), true);

    $reason_id  = isset($data['reason_id']) ? (int)$data['reason_id'] : 0;
    $is_active  = isset($data['is_active']) ? (int)$data['is_active'] : -1;

    if ($reason_id <= 0 || ($is_active !== 0 && $is_active !== 1)) {
        throw new Exception('Invalid data: reason_id and is_active (0/1) are required');
    }

    $stmt = $pdo->prepare("UPDATE reasons SET is_active = :is_active WHERE reason_id = :reason_id");
    $stmt->execute([
        ':is_active' => $is_active,
        ':reason_id' => $reason_id
    ]);

    if ($stmt->rowCount() === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Reason not found or no change'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Reason status updated',
        'reason_id' => $reason_id,
        'is_active' => $is_active
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
