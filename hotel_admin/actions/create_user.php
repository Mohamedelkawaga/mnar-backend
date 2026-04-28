<?php


declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

try {
    $data = json_decode(file_get_contents('php://input'), true);

    if ($data === null) {
        json_fail('Invalid JSON data');
    }

    $executor_user_id = (int)$auth_user['user_id'];
    $hotel_id = (int)$auth_user['hotel_id'];

    if (($auth_user['role'] ?? '') !== 'HOTEL_ADMIN') {
        http_response_code(403);
        json_fail('Only HOTEL_ADMIN can access this endpoint');
    }

    $full_name = trim((string)($data['full_name'] ?? ''));
    $username  = trim((string)($data['username'] ?? ''));
    $password  = trim((string)($data['password'] ?? ''));
    $phone     = trim((string)($data['phone'] ?? ''));
    $email     = trim((string)($data['email'] ?? ''));

    $dep_id = (int)($data['dep_id'] ?? 0);
    $position_id = (int)($data['position_id'] ?? 0);

    // ✅ الجديد
    $is_hotel_admin = (int)($data['is_hotel_admin'] ?? 0);

    // -----------------------
    // Basic Validation
    // -----------------------
    if ($full_name === '') json_fail('Full name is required');
    if ($username === '') json_fail('Username is required');
    if ($password === '') json_fail('Password is required');

    // ✅ فقط لو مش Hotel Admin
    if ($is_hotel_admin !== 1) {
        if ($dep_id <= 0) json_fail('Department ID is required');
        if ($position_id <= 0) json_fail('Position ID is required');
    }

    // -----------------------
    // Verify executor
    // -----------------------
    $stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ? AND hotel_id = ? LIMIT 1");
    $stmt->execute([$executor_user_id, $hotel_id]);
    $executor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$executor) json_fail('Executor user not found');
    if ($executor['role'] !== 'HOTEL_ADMIN') json_fail('Only HOTEL_ADMIN can create new users');

    // -----------------------
    // Username unique
    // -----------------------
    $stmt = $pdo->prepare("SELECT user_id FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        json_fail('Username already exists');
    }

    // -----------------------
    // Role Logic
    // -----------------------
    if ($is_hotel_admin === 1) {
        $role = 'HOTEL_ADMIN';
    } else {
        $stmt = $pdo->prepare("
            SELECT position_id, position_role, is_active
            FROM positions
            WHERE position_id = ?
            LIMIT 1
        ");
        $stmt->execute([$position_id]);
        $pos = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$pos) json_fail('Position not found');
        if ((int)$pos['is_active'] !== 1) json_fail('Position is not active');

        $role = (string)$pos['position_role'];
    }

    // -----------------------
    // Insert User
    // -----------------------
    $password_hash = password_hash($password, PASSWORD_BCRYPT);

    $stmt = $pdo->prepare("
        INSERT INTO users (hotel_id, full_name, username, password_hash, phone, email, role)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $hotel_id,
        $full_name,
        $username,
        $password_hash,
        $phone,
        $email,
        $role
    ]);

    $new_user_id = (int)$pdo->lastInsertId();

    // -----------------------
    // Link Department (only if NOT hotel admin)
    // -----------------------
    if ($is_hotel_admin !== 1) {
        $stmt = $pdo->prepare("
            INSERT INTO users_departments (user_id, hotel_id, dep_id, is_primary, position_id, created_by)
            VALUES (?, ?, ?, 1, ?, ?)
        ");
        $stmt->execute([
            $new_user_id,
            $hotel_id,
            $dep_id,
            $position_id,
            $executor_user_id
        ]);
    }

    // -----------------------
    // Response
    // -----------------------
    json_ok('User created successfully', [
        'user_id' => $new_user_id,
        'hotel_id' => $hotel_id,
        'role' => $role,
        'is_hotel_admin' => $is_hotel_admin
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    json_fail('Server error', ['error' => $e->getMessage()]);
}