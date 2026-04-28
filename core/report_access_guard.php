<?php
declare(strict_types=1);

require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/response.php';

function report_access_require(PDO $pdo): array
{
    $access_key = trim((string)($_GET['access_key'] ?? ''));
    if ($access_key === '') {
        json_fail('Missing access_key', 401);
    }

    $stmt = $pdo->prepare("
        SELECT
            id,
            access_key,
            report_id,
            report_name,
            section,
            endpoint_path,
            user_id,
            hotel_id,
            role,
            dep_id,
            payload_json,
            expires_at,
            is_active
        FROM report_access_tokens
        WHERE access_key = :access_key
        LIMIT 1
    ");
    $stmt->execute([':access_key' => $access_key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_fail('Invalid access key', 401);
    }

    if ((int)($row['is_active'] ?? 0) !== 1) {
        json_fail('Access key is inactive', 401);
    }

    $expires_at = (string)($row['expires_at'] ?? '');
    if ($expires_at === '' || strtotime($expires_at) === false || strtotime($expires_at) < time()) {
        json_fail('Access key expired', 401);
    }

    $payload = json_decode((string)($row['payload_json'] ?? ''), true);
    if (!is_array($payload)) {
        json_fail('Invalid access payload', 500);
    }

    try {
        $stmtTouch = $pdo->prepare("
            UPDATE report_access_tokens
            SET last_used_at = NOW()
            WHERE id = :id
            LIMIT 1
        ");
        $stmtTouch->execute([':id' => (int)$row['id']]);
    } catch (Throwable $e) {
    }

    return [
        'access_key' => (string)$row['access_key'],
        'report_id' => (int)$row['report_id'],
        'report_name' => (string)$row['report_name'],
        'section' => (string)$row['section'],
        'endpoint_path' => (string)$row['endpoint_path'],
        'user_id' => (int)$row['user_id'],
        'hotel_id' => (int)$row['hotel_id'],
        'role' => (string)$row['role'],
        'dep_id' => isset($row['dep_id']) ? (int)$row['dep_id'] : 0,
        'payload' => $payload,
        'expires_at' => $expires_at,
    ];
}