<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

function read_json_body(): array {
    static $cached = null;
    if ($cached !== null) return $cached;

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        $cached = [];
        return $cached;
    }

    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

function input_param(string $key) {
    if (isset($_GET[$key])) return $_GET[$key];
    if (isset($_POST[$key])) return $_POST[$key];
    $json = read_json_body();
    return $json[$key] ?? null;
}

try {

    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $dep_raw = input_param('target_dep_id');
    $dep_str = strv($dep_raw);

    if ($dep_str === '' || !ctype_digit($dep_str)) {
        json_fail('target_dep_id is required', 400);
    }

    $target_dep_id = (int)$dep_str;

    // -------------------------------
    // new_active_instructions (today)
    // -------------------------------
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM instructions_for_departments
        WHERE hotel_id = :hotel_id
          AND target_dep_id = :dep_id
          AND is_archived = 0
          AND DATE(created_at) = CURDATE()
    ");
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':dep_id'   => $target_dep_id
    ]);
    $new_active_instructions = (int)$stmt->fetchColumn();

    // -------------------------------
    // unread_instructions
    // -------------------------------
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM instructions_for_departments df
        WHERE df.hotel_id = :hotel_id
          AND df.target_dep_id = :dep_id
          AND df.is_archived = 0
          AND NOT EXISTS (
                SELECT 1
                FROM acknowledgements ack
                WHERE ack.entity_type = 'DEPARTMENT_INSTRUCTION'
                  AND ack.entity_id = df.instr_d_id
                  AND ack.user_id = :user_id
                  AND ack.ack_type = 'SEEN'
          )
    ");
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':dep_id'   => $target_dep_id,
        ':user_id'  => $user_id
    ]);
    $unread_instructions = (int)$stmt->fetchColumn();

    // -------------------------------
    // attachments_count
    // -------------------------------
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM attachments att
        JOIN instructions_for_departments df
          ON df.instr_d_id = att.entity_id
        WHERE att.entity_type = 'DEPARTMENT_INSTRUCTION'
          AND att.is_deleted = 0
          AND df.hotel_id = :hotel_id
          AND df.target_dep_id = :dep_id
          AND df.is_archived = 0
    ");
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':dep_id'   => $target_dep_id
    ]);
    $attachments_count = (int)$stmt->fetchColumn();

    // -------------------------------
    // un_acked_instructions
    // -------------------------------
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM instructions_for_departments df
        WHERE df.hotel_id = :hotel_id
          AND df.target_dep_id = :dep_id
          AND df.is_archived = 0
          AND NOT EXISTS (
                SELECT 1
                FROM acknowledgements ack
                WHERE ack.entity_type = 'DEPARTMENT_INSTRUCTION'
                  AND ack.entity_id = df.instr_d_id
                  AND ack.user_id = :user_id
                  AND ack.ack_type = 'AGREED'
          )
    ");
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':dep_id'   => $target_dep_id,
        ':user_id'  => $user_id
    ]);
    $un_acked_instructions = (int)$stmt->fetchColumn();

    // -------------------------------
    // RESPONSE
    // -------------------------------
    json_ok([
        'new_active_instructions' => $new_active_instructions,
        'unread_instructions'     => $unread_instructions,
        'attachments_count'      => $attachments_count,
        'un_acked_instructions'  => $un_acked_instructions,
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}