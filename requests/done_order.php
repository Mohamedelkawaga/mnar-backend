<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';
require_once __DIR__ . '/../core/notifications.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $data = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $req_id = (int)($data['req_id'] ?? 0);
    if ($req_id <= 0) {
        json_fail('Invalid data: req_id is required', 400);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT
            req_id,
            dep_id,
            created_by,
            status,
            finished_at,
            created_at,
            sla_minutes,
            details
        FROM guest_requests
        WHERE req_id = :req_id
          AND hotel_id = :hotel_id
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([
        ':req_id'   => $req_id,
        ':hotel_id' => $hotel_id,
    ]);
    $requestRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$requestRow) {
        $pdo->rollBack();
        json_fail('Order not found', 404);
    }

    if ($requestRow['finished_at'] !== null) {
        $pdo->rollBack();
        json_fail('Order already finished', 400);
    }

    $status = strtoupper(strv($requestRow['status'] ?? ''));
    if (!in_array($status, ['PENDING', 'LATE'], true)) {
        $pdo->rollBack();
        json_fail('Invalid order status', 400);
    }

    $dep_id      = (int)($requestRow['dep_id'] ?? 0);
    $created_by  = (int)($requestRow['created_by'] ?? 0);
    $details     = strv($requestRow['details'] ?? '');

    $stmt = $pdo->prepare("
        UPDATE guest_requests
        SET
            status = 'DONE',
            finished_by = :user_id,
            finished_at = NOW(),
            final_status = CASE
                WHEN TIMESTAMPDIFF(MINUTE, created_at, NOW()) <= COALESCE(sla_minutes, 0) THEN 'IN_TIME'
                ELSE 'LATE'
            END
        WHERE req_id = :req_id
          AND hotel_id = :hotel_id
          AND status IN ('PENDING', 'LATE')
          AND finished_at IS NULL
    ");
    $stmt->execute([
        ':user_id'  => $user_id,
        ':req_id'   => $req_id,
        ':hotel_id' => $hotel_id,
    ]);

    if ($stmt->rowCount() < 1) {
        $pdo->rollBack();
        json_fail('Not allowed or order not found', 403);
    }

    $stmt = $pdo->prepare("
        SELECT u.full_name, p.position_name
        FROM users u
        LEFT JOIN users_departments ud
            ON ud.user_id = u.user_id
           AND ud.hotel_id = :hotel_id
           AND ud.is_primary = 1
        LEFT JOIN positions p
            ON p.position_id = ud.position_id
        WHERE u.user_id = :user_id
          AND u.hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':user_id'  => $user_id,
        ':hotel_id' => $hotel_id,
    ]);
    $actorRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $actorLabel = trim(
        (string)($actorRow['full_name'] ?? '') .
        (empty($actorRow['position_name']) ? '' : ' · ' . (string)$actorRow['position_name'])
    );
    if ($actorLabel === '') {
        $actorLabel = 'User #' . $user_id;
    }

    $stmt = $pdo->prepare("
        SELECT final_status
        FROM guest_requests
        WHERE req_id = :req_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':req_id'   => $req_id,
        ':hotel_id' => $hotel_id,
    ]);
    $final_status = strv($stmt->fetchColumn());
    if ($final_status === '') {
        $final_status = 'IN_TIME';
    }

    try {
        $commentText = "Guest request completed by {$actorLabel} ({$final_status})";

        $stmt = $pdo->prepare("
            INSERT INTO comments
            (
                hotel_id,
                entity_type,
                entity_id,
                user_id,
                parent_id,
                preset_key,
                comment_text,
                source_type,
                created_at,
                is_deleted
            )
            VALUES
            (
                :hotel_id,
                'GUEST_REQUEST',
                :entity_id,
                :user_id,
                NULL,
                'DONE',
                :comment_text,
                'MNAR_SYSTEM',
                NOW(),
                0
            )
        ");
        $stmt->execute([
            ':hotel_id'     => $hotel_id,
            ':entity_id'    => $req_id,
            ':user_id'      => $user_id,
            ':comment_text' => $commentText,
        ]);
    } catch (Throwable $ignore) {
        // Never fail complete because comment logging failed.
    }

    try {
        $recipientIds = [];

        if ($created_by > 0 && $created_by !== $user_id) {
            $recipientIds[$created_by] = true;
        }

        $has_mgr_esc = false;
        $has_gm_esc  = false;

        try {
            $stmt = $pdo->prepare("
                SELECT 1
                FROM escalations
                WHERE req_id = :req_id
                  AND esc_level = 'MANAGER'
                LIMIT 1
            ");
            $stmt->execute([':req_id' => $req_id]);
            $has_mgr_esc = (bool)$stmt->fetchColumn();

            $stmt = $pdo->prepare("
                SELECT 1
                FROM escalations
                WHERE req_id = :req_id
                  AND esc_level = 'GM'
                LIMIT 1
            ");
            $stmt->execute([':req_id' => $req_id]);
            $has_gm_esc = (bool)$stmt->fetchColumn();
        } catch (Throwable $ignoreEsc) {
            // Ignore if escalations table does not exist in some environments.
        }

        if ($has_mgr_esc && $dep_id > 0) {
            $creator_dep_id = 0;

            if ($created_by > 0) {
                $stmt = $pdo->prepare("
                    SELECT dep_id
                    FROM users_departments
                    WHERE user_id = :user_id
                      AND hotel_id = :hotel_id
                      AND is_primary = 1
                    LIMIT 1
                ");
                $stmt->execute([
                    ':user_id'  => $created_by,
                    ':hotel_id' => $hotel_id,
                ]);
                $creator_dep_id = (int)($stmt->fetchColumn() ?: 0);
            }

            $stmt = $pdo->prepare("
                SELECT DISTINCT u.user_id
                FROM users u
                INNER JOIN users_departments ud
                    ON ud.user_id = u.user_id
                   AND ud.hotel_id = u.hotel_id
                WHERE u.hotel_id = :hotel_id
                  AND u.is_active = 1
                  AND u.role = 'MANAGER'
                  AND (
                        ud.dep_id = :request_dep_id
                        OR (:creator_dep_id > 0 AND ud.dep_id = :creator_dep_id)
                      )
            ");
            $stmt->execute([
                ':hotel_id'       => $hotel_id,
                ':request_dep_id' => $dep_id,
                ':creator_dep_id' => $creator_dep_id,
            ]);

            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $uid = (int)$uid;
                if ($uid > 0 && $uid !== $user_id) {
                    $recipientIds[$uid] = true;
                }
            }
        }

        if ($has_gm_esc) {
            $stmt = $pdo->prepare("
                SELECT DISTINCT user_id
                FROM users
                WHERE hotel_id = :hotel_id
                  AND is_active = 1
                  AND role = 'GM'
            ");
            $stmt->execute([
                ':hotel_id' => $hotel_id,
            ]);

            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $uid = (int)$uid;
                if ($uid > 0 && $uid !== $user_id) {
                    $recipientIds[$uid] = true;
                }
            }
        }

        $userIds = array_values(array_keys($recipientIds));

        if (!empty($userIds)) {
            $body = 'Guest request completed by ' . $actorLabel . ' | Final status: ' . $final_status;
            if ($details !== '') {
                $body .= ' | ' . $details;
            }

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'GUEST_REQUEST',
                'entity_id'     => $req_id,
                'title'         => 'Guest Request Completed',
                'body'          => $body,
                'notif_type'    => 'DONE',
                'event_key'     => "GUEST_REQUEST:{$req_id}:DONE",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $ignore) {
        // Never fail complete because notification insert failed.
    }

    $pdo->commit();

    json_ok([
        'req_id'        => $req_id,
        'status'        => 'DONE',
        'final_status'  => $final_status,
    ], 'OK');

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('done_guest_request error: ' . $e->getMessage());
    json_fail('Server error', 500);
}