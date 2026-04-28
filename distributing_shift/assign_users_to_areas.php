<?php

// declare(strict_types=1);

// header('Content-Type: application/json; charset=utf-8');

// require_once __DIR__ . '/../core/connect.php';
// require_once __DIR__ . '/../core/response.php';
// require_once __DIR__ . '/../core/auth_required.php';

// try {

//     // Auth
//     $auth_user_id = (int)($auth_user['user_id'] ?? 0);
//     $auth_hotel_id = (int)(
//         $auth_user['hotel_id']
//         ?? $auth_user['hotel']['hotel_id']
//         ?? 0
//     );

//     if ($auth_user_id <= 0 || $auth_hotel_id <= 0) {
//         json_fail('Unauthorized', 401);
//     }

//     $input  = json_decode((string)file_get_contents('php://input'), true) ?: [];

//     $dep_id  = (int)($input['dep_id'] ?? 0);
//     $area_id = (int)($input['area_id'] ?? 0);
//     $user_id = (int)($input['user_id'] ?? 0);

//     if ($dep_id <= 0 || $area_id <= 0 || $user_id <= 0) {
//         json_fail('Invalid data', 400);
//     }

//     // ✅ Security: role from DB (no role from body)
//     $stmt = $pdo->prepare("
//         SELECT role, is_active
//         FROM users
//         WHERE user_id = ?
//           AND hotel_id = ?
//         LIMIT 1
//     ");
//     $stmt->execute([$auth_user_id, $auth_hotel_id]);
//     $me = $stmt->fetch(PDO::FETCH_ASSOC);

//     if (!$me || (int)$me['is_active'] !== 1) {
//         json_fail('User not active', 403);
//     }

//     if (!in_array(strtoupper((string)$me['role']), ['MANAGER', 'GM'], true)) {
//         json_fail('Forbidden', 403);
//     }

//     // ✅ Manager must belong to dep_id
//     $stmt = $pdo->prepare("
//         SELECT 1
//         FROM users_departments
//         WHERE user_id = ?
//           AND hotel_id = ?
//           AND dep_id = ?
//         LIMIT 1
//     ");
//     $stmt->execute([$auth_user_id, $auth_hotel_id, $dep_id]);
//     if (!$stmt->fetch()) {
//         json_fail('Not assigned to this department', 403);
//     }

//     // ✅ Target user must belong to same dep_id and be active
//     $stmt = $pdo->prepare("
//         SELECT 1
//         FROM users u
//         INNER JOIN users_departments ud
//             ON ud.user_id = u.user_id
//            AND ud.hotel_id = u.hotel_id
//         WHERE u.user_id = ?
//           AND u.hotel_id = ?
//           AND u.is_active = 1
//           AND ud.dep_id = ?
//         LIMIT 1
//     ");
//     $stmt->execute([$user_id, $auth_hotel_id, $dep_id]);
//     if (!$stmt->fetch()) {
//         json_fail('Invalid target user', 400);
//     }

//     // ✅ Area must exist, be active, and belong to dep_id
//     $stmt = $pdo->prepare("
//         SELECT 1
//         FROM room_areas
//         WHERE hotel_id = ?
//           AND area_id = ?
//           AND dep_id = ?
//           AND is_active = 1
//         LIMIT 1
//     ");
//     $stmt->execute([$auth_hotel_id, $area_id, $dep_id]);
//     if (!$stmt->fetch()) {
//         json_fail('Invalid area', 400);
//     }

//     $pdo->beginTransaction();

//     // ✅ task_assignments is the unified assignments table
//     // Active assignment = completed_at IS NULL
//     $stmt = $pdo->prepare("
//         SELECT id, completed_at
//         FROM task_assignments
//         WHERE hotel_id = ?
//           AND task_type = 'distributing_shift'
//           AND task_id = ?
//           AND assigned_to = ?
//         ORDER BY id DESC
//         LIMIT 1
//     ");
//     $stmt->execute([$auth_hotel_id, $area_id, $user_id]);
//     $existing = $stmt->fetch(PDO::FETCH_ASSOC);

//     if ($existing) {

//         $assignment_id = (int)$existing['id'];

//         if (is_null($existing['completed_at'])) {
//             $pdo->commit();
//             json_ok([
//                 'added' => false,
//                 'assignment_id' => $assignment_id,
//             ]);
//         }

//         // Reactivate existing (set completed_at back to NULL)
//         $stmt = $pdo->prepare("
//             UPDATE task_assignments
//             SET completed_at = NULL,
//                 assigned_by = ?,
//                 assigned_at = NOW()
//             WHERE id = ?
//               AND hotel_id = ?
//         ");
//         $stmt->execute([$auth_user_id, $assignment_id, $auth_hotel_id]);

//         $pdo->commit();

//         json_ok([
//             'added' => true,
//             'assignment_id' => $assignment_id,
//         ]);
//     }

//     // Insert new assignment (ADD only)
//     $stmt = $pdo->prepare("
//         INSERT INTO task_assignments
//             (assigned_at, assigned_by, task_type, task_id, assigned_to, assignment_type, completed_at, hotel_id)
//         VALUES
//             (NOW(), ?, 'distributing_shift', ?, ?, 'collaborator', NULL, ?)
//     ");
//     $stmt->execute([$auth_user_id, $area_id, $user_id, $auth_hotel_id]);

//     $assignment_id = (int)$pdo->lastInsertId();

//     $pdo->commit();

//     json_ok([
//         'added' => true,
//         'assignment_id' => $assignment_id,
//     ]);

// } catch (Throwable $e) {

//     if (isset($pdo) && $pdo->inTransaction()) {
//         $pdo->rollBack();
//     }

//     json_fail('Server error', [
//         'error' => $e->getMessage()
//     ]);
// }
