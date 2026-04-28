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
            status,
            final_status,
            finished_at,
            created_by,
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

    $created_by = (int)($requestRow['created_by'] ?? 0);
    if ($created_by !== $user_id) {
        $pdo->rollBack();
        json_fail('Not allowed', 403);
    }

    $dep_id = (int)($requestRow['dep_id'] ?? 0);
    $details = strv($requestRow['details'] ?? '');

    $status = strtoupper(strv($requestRow['status'] ?? ''));
    $finished_at = $requestRow['finished_at'] ?? null;

    if (!in_array($status, ['DONE', 'CANCELED'], true) && $finished_at === null) {
        $pdo->rollBack();
        json_fail('Request is not finished', 400);
    }

    $stmt = $pdo->prepare("
        UPDATE guest_requests
        SET
            created_at = NOW(),
            status = 'PENDING',
            final_status = NULL,
            finished_at = NULL,
            finished_by = NULL
        WHERE req_id = :req_id
          AND hotel_id = :hotel_id
          AND created_by = :created_by
        LIMIT 1
    ");
    $stmt->execute([
        ':req_id'     => $req_id,
        ':hotel_id'   => $hotel_id,
        ':created_by' => $user_id,
    ]);

    if ($stmt->rowCount() < 1) {
        $pdo->rollBack();
        json_fail('Not allowed or request not found', 403);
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

    try {
        $commentText = "Guest request reopened by {$actorLabel}";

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
                'REOPENED',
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
        // Never fail reopen because comment logging failed.
    }

    try {
        if ($dep_id > 0) {
            $stmt = $pdo->prepare("
                SELECT DISTINCT ud.user_id
                FROM users_departments ud
                INNER JOIN users u
                    ON u.user_id = ud.user_id
                   AND u.hotel_id = ud.hotel_id
                WHERE ud.hotel_id = :hotel_id
                  AND ud.dep_id = :dep_id
                  AND u.is_active = 1
                  AND u.role = 'STAFF'
            ");
            $stmt->execute([
                ':hotel_id' => $hotel_id,
                ':dep_id'   => $dep_id,
            ]);

            $userIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $userIds = array_values(array_unique(array_filter(
                $userIds,
                static fn($id) => (int)$id !== $user_id
            )));

            if (!empty($userIds)) {
                $body = 'Guest request reopened by ' . $actorLabel;
                if ($details !== '') {
                    $body .= ' | ' . $details;
                }

                $base = [
                    'hotel_id'      => $hotel_id,
                    'actor_user_id' => $user_id,
                    'entity_type'   => 'GUEST_REQUEST',
                    'entity_id'     => $req_id,
                    'title'         => 'Guest Request Reopened',
                    'body'          => $body,
                    'notif_type'    => 'REOPENED',
                    'event_key'     => "GUEST_REQUEST:{$req_id}:REOPENED",
                ];

                notif_broadcast($pdo, $userIds, $base);
            }
        }
    } catch (Throwable $ignore) {
        // Never fail reopen because notification insert failed.
    }

    $pdo->commit();

    json_ok([
        'req_id'  => $req_id,
        'status'  => 'PENDING',
    ], 'OK');

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('reopen_guest_request error: ' . $e->getMessage());
    json_fail('Server error', 500);
}