<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/main_gate.php';



try {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '[]', true);

    $text_ar = trim((string)($data['text_ar'] ?? ''));
    $text_en = trim((string)($data['text_en'] ?? ''));
    $sort_order = isset($data['sort_order']) ? (int)$data['sort_order'] : 0;
    $is_active = isset($data['is_active']) ? (int)$data['is_active'] : 1;

    if ($text_ar === '' || $text_en === '') {
        send_json(false, 'text_ar and text_en are required', null, 400);
    }

    if ($sort_order < 0) $sort_order = 0;
    $is_active = ($is_active === 0) ? 0 : 1;

    $stmt = $pdo->prepare("
        INSERT INTO GC_QUESTIONS (GCQ_TEXT_AR, GCQ_TEXT_EN, GCQ_SORT_ORDER, GCQ_IS_ACTIVE)
        VALUES (:ar, :en, :ord, :act)
    ");

    $stmt->execute([
        ':ar'  => $text_ar,
        ':en'  => $text_en,
        ':ord' => $sort_order,
        ':act' => $is_active
    ]);

    send_json(true, 'Question created', [
        'GCQ_ID' => (int)$pdo->lastInsertId()
    ], 201);

} catch (Throwable $e) {
    send_json(false, 'Server error', ['error' => $e->getMessage()], 500);
}
