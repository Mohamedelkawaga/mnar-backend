<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/main_gate.php';

try {
    $data = json_decode(file_get_contents('php://input'), true);

    $reason_name  = trim((string)($data['reason_name'] ?? ''));
    $reason_group = trim((string)($data['reason_group'] ?? ''));
    $is_active    = isset($data['is_active']) ? (int)$data['is_active'] : 1;

    if ($reason_name === '' || $reason_group === '') {
        throw new Exception('Invalid data');
    }

    // tinyint(1) safe values
    $is_active = ($is_active === 0) ? 0 : 1;

    $stmt = $pdo->prepare("
        INSERT INTO reasons (reason_name, reason_group, is_active)
        VALUES (:reason_name, :reason_group, :is_active)
    ");

    $stmt->execute([
        ':reason_name'  => $reason_name,
        ':reason_group' => $reason_group,
        ':is_active'    => $is_active
    ]);

    echo json_encode([
        'success'   => true,
        'message'   => 'Reason created',
        'reason_id' => (int)$pdo->lastInsertId()
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
