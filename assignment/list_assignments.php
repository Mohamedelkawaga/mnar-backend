<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/_helpers.php';

try {
    $entity_type = normalize_task_type((string)($_GET['entity_type'] ?? $_GET['task_type'] ?? ''));
    $entity_id   = (int)($_GET['entity_id'] ?? $_GET['task_id'] ?? 0);

    if ($entity_type === '' || $entity_id <= 0) {
        json_ok(['assignments' => []]);
    }

    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $dep_id   = (int)($auth_user['dep_id'] ?? 0);

    if ($hotel_id <= 0) {
        http_response_code(401);
        json_fail('Unauthorized');
    }

    if ($dep_id === 1) {
        $sql = "
            SELECT
                a.id AS assignment_id,
                a.assigned_at,
                a.assignment_type,
                a.assigned_to,
                uto.full_name AS assigned_to_name,
                pto.position_name AS assigned_to_position,
                a.assigned_by,
                uby.full_name AS assigned_by_name,
                pby.position_name AS assigned_by_position
            FROM assignments a
            LEFT JOIN users uto
                   ON uto.user_id = a.assigned_to
                  AND uto.hotel_id = a.hotel_id
            LEFT JOIN users uby
                   ON uby.user_id = a.assigned_by
                  AND uby.hotel_id = a.hotel_id

            LEFT JOIN (
                SELECT ud1.user_id, ud1.position_id
                FROM users_departments ud1
                JOIN (
                    SELECT user_id, MIN(position_id) AS min_pos
                    FROM users_departments
                    WHERE hotel_id = :hotel_id
                    GROUP BY user_id
                ) m
                  ON m.user_id = ud1.user_id
                 AND m.min_pos = ud1.position_id
                WHERE ud1.hotel_id = :hotel_id
            ) ud_to
                   ON ud_to.user_id = a.assigned_to
            LEFT JOIN positions pto
                   ON pto.position_id = ud_to.position_id

            LEFT JOIN (
                SELECT ud1.user_id, ud1.position_id
                FROM users_departments ud1
                JOIN (
                    SELECT user_id, MIN(position_id) AS min_pos
                    FROM users_departments
                    WHERE hotel_id = :hotel_id
                    GROUP BY user_id
                ) m
                  ON m.user_id = ud1.user_id
                 AND m.min_pos = ud1.position_id
                WHERE ud1.hotel_id = :hotel_id
            ) ud_by
                   ON ud_by.user_id = a.assigned_by
            LEFT JOIN positions pby
                   ON pby.position_id = ud_by.position_id

            WHERE a.hotel_id = :hotel_id
              AND a.entity_type = :entity_type
              AND a.entity_id = :entity_id
            ORDER BY a.assigned_at DESC, a.id DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':hotel_id'    => $hotel_id,
            ':entity_type' => $entity_type,
            ':entity_id'   => $entity_id,
        ]);
    } else {
        $sql = "
            SELECT
                a.id AS assignment_id,
                a.assigned_at,
                a.assignment_type,
                a.assigned_to,
                uto.full_name AS assigned_to_name,
                pto.position_name AS assigned_to_position,
                a.assigned_by,
                uby.full_name AS assigned_by_name,
                pby.position_name AS assigned_by_position
            FROM assignments a
            LEFT JOIN users uto
                   ON uto.user_id = a.assigned_to
                  AND uto.hotel_id = a.hotel_id
            LEFT JOIN users uby
                   ON uby.user_id = a.assigned_by
                  AND uby.hotel_id = a.hotel_id

            LEFT JOIN users_departments ud_to
                   ON ud_to.user_id = a.assigned_to
                  AND ud_to.hotel_id = :hotel_id
                  AND ud_to.dep_id = :dep_id
            LEFT JOIN positions pto
                   ON pto.position_id = ud_to.position_id

            LEFT JOIN users_departments ud_by
                   ON ud_by.user_id = a.assigned_by
                  AND ud_by.hotel_id = :hotel_id
                  AND ud_by.dep_id = :dep_id
            LEFT JOIN positions pby
                   ON pby.position_id = ud_by.position_id

            WHERE a.hotel_id = :hotel_id
              AND a.entity_type = :entity_type
              AND a.entity_id = :entity_id
            ORDER BY a.assigned_at DESC, a.id DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':hotel_id'    => $hotel_id,
            ':dep_id'      => $dep_id,
            ':entity_type' => $entity_type,
            ':entity_id'   => $entity_id,
        ]);
    }

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    json_ok([
        'assignments' => $rows,
    ]);

} catch (Throwable $e) {
    json_fail($e->getMessage());
}