<?php

// declare(strict_types=1);

// header('Content-Type: application/json; charset=utf-8');

// require_once __DIR__ . '/../core/connect.php';
// require_once __DIR__ . '/../core/response.php';
// require_once __DIR__ . '/../core/auth_required.php';

// function strv($v): string {
//     return trim((string)($v ?? ''));
// }

// try {
//     // hotel/user are taken ONLY from token
//     $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
//     $user_id  = (int)($auth_user['user_id'] ?? 0);

//     if ($hotel_id <= 0 || $user_id <= 0) {
//         json_fail('Unauthorized', 401);
//     }

//     $entity_type = strtoupper(strv($_GET['entity_type'] ?? ''));
//     $role        = strtoupper(strv($_GET['role'] ?? ''));

//     if ($entity_type === '') json_fail('entity_type is required', 400);
//     if ($role === '') json_fail('role is required', 400);

//     // Optional allowlist for entity_type (extend as needed)
//     $allowed_entity_types = ['GUEST_REQUEST', 'HOTEL_NEWS'];
//     if (!in_array($entity_type, $allowed_entity_types, true)) {
//         json_fail('Invalid entity_type', 400);
//     }

//     // Optional: restrict role to known values (extend as needed)
//     $allowed_roles = ['STAFF', 'MANAGER', 'GM', 'ADMIN'];
//     if (!in_array($role, $allowed_roles, true)) {
//         json_fail('Invalid role', 400);
//     }

//     // (Optional security) If you want: ensure caller can request presets for that role.
//     // Example: STAFF can only request STAFF presets; MANAGER/GM can request any.
//     // If you DON'T want this restriction, delete this block.
//     $caller_role = strtoupper((string)($auth_user['role'] ?? ''));
//     if ($caller_role === 'STAFF' && $role !== 'STAFF') {
//         json_fail('Forbidden', 403);
//     }

//     $stmt = $pdo->prepare("
//         SELECT preset_key, label_en, label_ar
//         FROM comment_presets
//         WHERE entity_type = :entity_type COLLATE utf8mb4_unicode_ci
//           AND role        = :role        COLLATE utf8mb4_unicode_ci
//           AND is_active = 1
//         ORDER BY id ASC
//     ");
//     $stmt->execute([
//         ':entity_type' => $entity_type,
//         ':role'        => $role
//     ]);

//     $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

//     json_ok(['presets' => $rows], 'OK');

// } catch (Throwable $e) {
//     json_fail('Server error', 500);
// }