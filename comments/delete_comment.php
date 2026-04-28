<?php

// declare(strict_types=1);

// header('Content-Type: application/json; charset=utf-8');

// require_once __DIR__ . '/../core/connect.php';
// require_once __DIR__ . '/../core/response.php';
// require_once __DIR__ . '/../core/auth_required.php';

// try {
//     if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
//         json_fail('Method not allowed', 405);
//     }

//     // hotel/user are taken ONLY from token
//     $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
//     $user_id  = (int)($auth_user['user_id'] ?? 0);

//     if ($hotel_id <= 0 || $user_id <= 0) {
//         json_fail('Unauthorized', 401);
//     }

//     $input = json_decode((string)file_get_contents('php://input'), true) ?: [];
//     if (!is_array($input)) {
//         json_fail('Invalid JSON', 400);
//     }

//     $comment_id = (int)($input['comment_id'] ?? 0);
//     if ($comment_id <= 0) {
//         json_fail('Missing required fields', 400);
//     }

//     // 1) Fetch comment + enforce same hotel + not deleted
//     $stmt = $pdo->prepare("
//         SELECT comment_id, user_id, hotel_id
//         FROM comments
//         WHERE comment_id = :cid
//           AND is_deleted = 0
//         LIMIT 1
//     ");
//     $stmt->execute([':cid' => $comment_id]);
//     $comment = $stmt->fetch(PDO::FETCH_ASSOC);

//     if (!$comment) {
//         json_fail('Comment not found', 404);
//     }

//     if ((int)$comment['hotel_id'] !== $hotel_id) {
//         json_fail('Unauthorized', 401);
//     }

//     // 2) Fetch role for auth user (same hotel + active)
//     $stmt = $pdo->prepare("
//         SELECT role
//         FROM users
//         WHERE user_id = :uid
//           AND hotel_id = :hid
//           AND is_active = 1
//         LIMIT 1
//     ");
//     $stmt->execute([':uid' => $user_id, ':hid' => $hotel_id]);
//     $user = $stmt->fetch(PDO::FETCH_ASSOC);

//     if (!$user) {
//         json_fail('Unauthorized', 401);
//     }

//     $isOwner   = ((int)$comment['user_id'] === $user_id);
//     $isManager = in_array((string)($user['role'] ?? ''), ['MANAGER', 'GM'], true);

//     if (!$isOwner && !$isManager) {
//         json_fail("You don't have permission to delete this comment", 403);
//     }

//     // 3) Soft delete (also enforce hotel_id in update as defense-in-depth)
//     $stmt = $pdo->prepare("
//         UPDATE comments
//         SET is_deleted = 1
//         WHERE comment_id = :cid
//           AND hotel_id = :hid
//     ");
//     $stmt->execute([':cid' => $comment_id, ':hid' => $hotel_id]);

//     json_ok([], 'Comment deleted');

// } catch (Throwable $e) {
//     json_fail('Server error', 500);
// }