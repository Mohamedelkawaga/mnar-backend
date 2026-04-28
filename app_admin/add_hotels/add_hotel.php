<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

try {

    $user_id = (int)($auth_user['user_id'] ?? 0);
    if ($user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode(file_get_contents('php://input'), true) ?: [];

    $hotel_name = strv($data['hotel_name'] ?? '');
    $country    = strv($data['country'] ?? '');
    $city       = strv($data['city'] ?? '');
    $email      = strv($data['email'] ?? '');
    $sla        = (int)($data['default_sla'] ?? 30);
    $expires_at = strv($data['expires_at'] ?? '');

    if ($hotel_name === '') {
        json_fail('Hotel name required', 400);
    }

    $stmt = $pdo->prepare("
        INSERT INTO hotels
        (hotel_name, country, city, email, default_sla, expires_at, is_active, created_at)
        VALUES
        (:name, :country, :city, :email, :sla, :expires, 1, NOW())
    ");

    $stmt->execute([
        ':name' => $hotel_name,
        ':country' => $country ?: null,
        ':city' => $city ?: null,
        ':email' => $email ?: null,
        ':sla' => $sla,
        ':expires' => $expires_at ?: null,
    ]);

    json_ok([
        'hotel_id' => (int)$pdo->lastInsertId()
    ], 'Hotel created');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}