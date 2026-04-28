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

    $req_id  = (int)($data['req_id'] ?? 0);
    $new_sla = (int)($data['sla_minutes'] ?? 0);

    if ($req_id <= 0 || $new_sla <= 0) {
        json_fail('Invalid data', 400);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT role
        FROM users
        WHERE user_id = :user_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':user_id'  => $user_id,
        ':hotel_id' => $hotel_id,
    ]);
    $role = strtoupper(strv($stmt->fetchColumn()));

    if ($role !== 'MANAGER') {
        $pdo->rollBack();
        json_fail('Not allowed', 403);
    }

    $stmt = $pdo->prepare("
        SELECT
            req_id,
            dep_id,
            created_by,
            created_at,
            status,
            finished_at,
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
        json_fail('Request not found', 404);
    }

    if ($requestRow['finished_at'] !== null) {
        $pdo->rollBack();
        json_fail('Request already finished', 400);
    }

    $current_status = strtoupper(strv($requestRow['status'] ?? ''));
    if (!in_array($current_status, ['PENDING', 'LATE'], true)) {
        $pdo->rollBack();
        json_fail('Invalid request status', 400);
    }

    $req_dep_id = (int)($requestRow['dep_id'] ?? 0);
    $created_by = (int)($requestRow['created_by'] ?? 0);
    $details    = strv($requestRow['details'] ?? '');
    $created_at_s = strv($requestRow['created_at'] ?? '');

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
        UPDATE guest_requests
        SET sla_minutes = :sla_minutes
        WHERE req_id = :req_id
          AND hotel_id = :hotel_id
    ");
    $stmt->execute([
        ':sla_minutes' => $new_sla,
        ':req_id'      => $req_id,
        ':hotel_id'    => $hotel_id,
    ]);

    $created_at = new DateTime($created_at_s);
    $deadline   = (clone $created_at)->modify("+{$new_sla} minutes");
    $now        = new DateTime();

    $new_status = ($now <= $deadline) ? 'PENDING' : 'LATE';

    $stmt = $pdo->prepare("
        UPDATE guest_requests
        SET status = :status
        WHERE req_id = :req_id
          AND hotel_id = :hotel_id
    ");
    $stmt->execute([
        ':status'   => $new_status,
        ':req_id'   => $req_id,
        ':hotel_id' => $hotel_id,
    ]);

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

    try {
        $commentText = "SLA updated by {$actorLabel}. New SLA: {$new_sla} minutes. Status: {$new_status}";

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
                'UPDATED',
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
        // Never fail SLA update because comment logging failed.
    }

    try {
        $recipientIds = [];

        if ($created_by > 0 && $created_by !== $user_id) {
            $recipientIds[$created_by] = true;
        }

        $managerDepIds = [];
        if ($creator_dep_id > 0) {
            $managerDepIds[$creator_dep_id] = true;
        }
        if ($req_dep_id > 0) {
            $managerDepIds[$req_dep_id] = true;
        }

        if (!empty($managerDepIds)) {
            $placeholders = implode(',', array_fill(0, count($managerDepIds), '?'));

            $stmt = $pdo->prepare("
                SELECT DISTINCT u.user_id
                FROM users u
                INNER JOIN users_departments ud
                    ON ud.user_id = u.user_id
                   AND ud.hotel_id = u.hotel_id
                WHERE u.hotel_id = ?
                  AND u.is_active = 1
                  AND u.role = 'MANAGER'
                  AND ud.dep_id IN ($placeholders)
            ");
            $stmt->execute(array_merge([$hotel_id], array_keys($managerDepIds)));

            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $uid = (int)$uid;
                if ($uid > 0 && $uid !== $user_id) {
                    $recipientIds[$uid] = true;
                }
            }
        }

        $userIds = array_values(array_keys($recipientIds));

        if (!empty($userIds)) {
            $body = 'SLA updated by ' . $actorLabel . ' | New SLA: ' . $new_sla . ' minutes | Status: ' . $new_status;
            if ($details !== '') {
                $body .= ' | ' . $details;
            }

            $base = [
                'hotel_id'      => $hotel_id,
                'actor_user_id' => $user_id,
                'entity_type'   => 'GUEST_REQUEST',
                'entity_id'     => $req_id,
                'title'         => 'Guest Request SLA Updated',
                'body'          => $body,
                'notif_type'    => 'UPDATED',
                'event_key'     => "GUEST_REQUEST:{$req_id}:UPDATED:SLA",
            ];

            notif_broadcast($pdo, $userIds, $base);
        }
    } catch (Throwable $ignore) {
        // Never fail SLA update because notification insert failed.
    }

    $pdo->commit();

    json_ok([
        'req_id'       => $req_id,
        'sla_minutes'  => $new_sla,
        'status'       => $new_status,
    ], 'OK');

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('update_guest_request_sla error: ' . $e->getMessage());
    json_fail('Server error', 500);
}