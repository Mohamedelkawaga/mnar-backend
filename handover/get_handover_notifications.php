<?php

// declare(strict_types=1);

// header('Content-Type: application/json; charset=utf-8');
// require_once __DIR__ . '/../core/connect.php';
// require_once __DIR__ . '/../core/main_gate.php';

// try {
//     $user_id = (int)($_GET['user_id'] ?? 0);
//     if ($user_id <= 0) {
//         throw new Exception('Invalid user_id');
//     }

//     $q = $pdo->prepare("
//         SELECT notif_id, entity_type, entity_id, title, body, is_read, created_at
//         FROM notifications
//         WHERE user_id=:uid
//           AND entity_type='TASK'
//         ORDER BY created_at DESC
//         LIMIT 50
//     ");
//     $q->execute([':uid' => $user_id]);

//     echo json_encode(['success' => true, 'data' => $q->fetchAll(PDO::FETCH_ASSOC)]);

// } catch (Throwable $e) {
//     echo json_encode(['success' => false, 'message' => $e->getMessage()]);
// }
