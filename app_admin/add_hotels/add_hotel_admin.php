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

    $created_by = (int)($auth_user['user_id'] ?? 0);

    if ($created_by <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode(file_get_contents('php://input'), true) ?: [];

    $full_name = strv($data['full_name'] ?? '');
    $username  = strv($data['username'] ?? '');
    $password  = strv($data['password'] ?? '');
    $hotel_id  = (int)($data['hotel_id'] ?? 0);
    $email     = strv($data['email'] ?? '');
    $phone     = strv($data['phone'] ?? '');

    if ($full_name === '' || $username === '' || $password === '' || $hotel_id <= 0) {
        json_fail('Missing required fields', 400);
    }

    // check username
    $check = $pdo->prepare("SELECT user_id FROM users WHERE username = ?");
    $check->execute([$username]);
    if ($check->fetch()) {
        json_fail('Username already exists', 400);
    }

    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("
        INSERT INTO users
        (full_name, username, password_hash, role, hotel_id, email, phone, created_by, is_active, created_at)
        VALUES
        (:name, :username, :pass, 'HOTEL_ADMIN', :hotel_id, :email, :phone, :created_by, 1, NOW())
    ");

    $stmt->execute([
        ':name'       => $full_name,
        ':username'   => $username,
        ':pass'       => $password_hash,
        ':hotel_id'   => $hotel_id,
        ':email'      => $email ?: null,
        ':phone'      => $phone ?: null,
        ':created_by' => $created_by,
    ]);

    json_ok([], 'Hotel admin created');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}