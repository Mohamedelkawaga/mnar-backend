<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/main_gate.php';

try {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw ?: '[]', true);

    $question_id = isset($data['question_id']) ? (int)$data['question_id'] : 0;
    if ($question_id <= 0) {
        send_json(false, 'question_id is required', null, 400);
    }

    // Optional fields (but at least one must be provided)
    $has_ar   = array_key_exists('text_ar', $data);
    $has_en   = array_key_exists('text_en', $data);
    $has_sort = array_key_exists('sort_order', $data);

    if (!$has_ar && !$has_en && !$has_sort) {
        send_json(false, 'Provide at least one of: text_ar, text_en, sort_order', null, 400);
    }

    $fields = [];
    $params = [':id' => $question_id];

    if ($has_ar) {
        $text_ar = trim((string)$data['text_ar']);
        if ($text_ar === '') {
            send_json(false, 'text_ar cannot be empty', null, 400);
        }
        $fields[] = "GCQ_TEXT_AR = :ar";
        $params[':ar'] = $text_ar;
    }

    if ($has_en) {
        $text_en = trim((string)$data['text_en']);
        if ($text_en === '') {
            send_json(false, 'text_en cannot be empty', null, 400);
        }
        $fields[] = "GCQ_TEXT_EN = :en";
        $params[':en'] = $text_en;
    }

    if ($has_sort) {
        $sort_order = (int)$data['sort_order'];
        if ($sort_order < 0) $sort_order = 0;
        $fields[] = "GCQ_SORT_ORDER = :ord";
        $params[':ord'] = $sort_order;
    }

    $sql = "UPDATE GC_QUESTIONS SET " . implode(", ", $fields) . " WHERE GCQ_ID = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    if ($stmt->rowCount() === 0) {
        // قد يكون نفس القيم أو السؤال غير موجود
        $check = $pdo->prepare("SELECT 1 FROM GC_QUESTIONS WHERE GCQ_ID = :id");
        $check->execute([':id' => $question_id]);
        if (!$check->fetchColumn()) {
            send_json(false, 'Question not found', null, 404);
        }
        send_json(true, 'No changes', ['GCQ_ID' => $question_id]);
    }

    // رجّع البيانات بعد التعديل لتسهيل UI
    $q = $pdo->prepare("
        SELECT GCQ_ID, GCQ_TEXT_AR, GCQ_TEXT_EN, GCQ_SORT_ORDER, GCQ_IS_ACTIVE, GCQ_CREATED_AT
        FROM GC_QUESTIONS
        WHERE GCQ_ID = :id
        LIMIT 1
    ");
    $q->execute([':id' => $question_id]);
    $row = $q->fetch();

    send_json(true, 'Question updated', $row);

} catch (Throwable $e) {
    send_json(false, 'Server error', ['error' => $e->getMessage()], 500);
}
