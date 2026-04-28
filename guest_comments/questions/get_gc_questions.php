<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/main_gate.php';

try {
    $only_active = isset($_GET['only_active']) ? (int)$_GET['only_active'] : 0;
    $only_active = ($only_active === 1) ? 1 : 0;

    if ($only_active === 1) {
        $stmt = $pdo->query("
            SELECT GCQ_ID, GCQ_TEXT_AR, GCQ_TEXT_EN, GCQ_SORT_ORDER, GCQ_IS_ACTIVE, GCQ_CREATED_AT
            FROM GC_QUESTIONS
            WHERE GCQ_IS_ACTIVE = 1
            ORDER BY GCQ_SORT_ORDER ASC, GCQ_ID ASC
        ");
    } else {
        $stmt = $pdo->query("
            SELECT GCQ_ID, GCQ_TEXT_AR, GCQ_TEXT_EN, GCQ_SORT_ORDER, GCQ_IS_ACTIVE, GCQ_CREATED_AT
            FROM GC_QUESTIONS
            ORDER BY GCQ_SORT_ORDER ASC, GCQ_ID ASC
        ");
    }

    $rows = $stmt->fetchAll();
    send_json(true, 'OK', [
        'count' => count($rows),
        'items' => $rows
    ]);

} catch (Throwable $e) {
    send_json(false, 'Server error', ['error' => $e->getMessage()], 500);
}
