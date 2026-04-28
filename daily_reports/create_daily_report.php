<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string
{
    return trim((string)($v ?? ''));
}

function user_has_daily_report_access(PDO $pdo, int $hotel_id, int $user_id): bool
{
    $stmt = $pdo->prepare("
        SELECT 1
        FROM users_departments
        WHERE hotel_id = :hotel_id
          AND user_id = :user_id
          AND dep_id = 3
        LIMIT 1
    ");
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':user_id'  => $user_id,
    ]);

    return (bool)$stmt->fetchColumn();
}

/**
 * Create notifications for a newly created daily report:
 * - Send to all active users in same hotel
 * - Exclude creator
 * - Uses entity_type = 'DAILY_REPORTS'
 * - Uses notif_type = 'CREATED'
 * - Uses per-user event_key to avoid duplicates
 */
function notify_daily_report_created(
    PDO $pdo,
    int $hotel_id,
    int $dr_id,
    int $created_by,
    string $report_date
): void {
    $sql = "
        INSERT IGNORE INTO notifications
        (
            hotel_id,
            user_id,
            actor_user_id,
            entity_type,
            entity_id,
            title,
            body,
            is_read,
            created_at,
            updated_at,
            event_key,
            notif_type
        )
        SELECT
            :hotel_id AS hotel_id,
            u.user_id AS user_id,
            :actor_user_id AS actor_user_id,
            'DAILY_REPORTS' AS entity_type,
            :entity_id AS entity_id,
            CONCAT('New Daily Report #', :entity_id) AS title,
            CONCAT('A new daily report was added for date ', :report_date) AS body,
            0 AS is_read,
            NOW() AS created_at,
            NOW() AS updated_at,
            CONCAT('DR:', :entity_id, ':CREATED:', u.user_id) AS event_key,
            'CREATED' AS notif_type
        FROM users u
        WHERE u.hotel_id = :hotel_id
          AND u.is_active = 1
          AND u.user_id <> :created_by
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':hotel_id'      => $hotel_id,
        ':actor_user_id' => $created_by,
        ':entity_id'     => $dr_id,
        ':report_date'   => $report_date,
        ':created_by'    => $created_by,
    ]);
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $auth_user_id = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $auth_user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    // Only dep_id = 3 can create/update daily reports
    if (!user_has_daily_report_access($pdo, $hotel_id, $auth_user_id)) {
        json_fail('Forbidden', 403);
    }

    $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
date_default_timezone_set('Africa/Cairo');
    $today = date('Y-m-d');

    // user_id: optional from payload, otherwise token user
    $user_id = (int)($data['user_id'] ?? 0);
    if ($user_id <= 0) {
        $user_id = $auth_user_id;
    }

    $stmt = $pdo->prepare("
        SELECT user_id
        FROM users
        WHERE user_id = :user_id
          AND hotel_id = :hotel_id
          AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([
        ':user_id'  => $user_id,
        ':hotel_id' => $hotel_id,
    ]);
    $user_ok = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user_ok) {
        json_fail('Invalid user_id', 400);
    }

    // report_date is always today from server side
    $report_date = $today;

    $occ     = (float)($data['occ'] ?? 0);
    $arr     = (int)($data['arr'] ?? 0);
    $dep     = (int)($data['dep'] ?? 0);
    $rm_rev  = (float)($data['rm_rev'] ?? 0);
    $tot_rev = (float)($data['tot_rev'] ?? 0);
    $adr     = (float)($data['adr'] ?? 0);
    $revpar  = (float)($data['revpar'] ?? 0);

    if ($occ < 0 || $occ > 100) {
        json_fail('Invalid occ', 400);
    }
    if ($arr < 0) {
        json_fail('Invalid arr', 400);
    }
    if ($dep < 0) {
        json_fail('Invalid dep', 400);
    }
    if ($rm_rev < 0) {
        json_fail('Invalid rm_rev', 400);
    }
    if ($tot_rev < 0) {
        json_fail('Invalid tot_rev', 400);
    }
    if ($adr < 0) {
        json_fail('Invalid adr', 400);
    }
    if ($revpar < 0) {
        json_fail('Invalid revpar', 400);
    }

    // one report per hotel per today
    $stmt = $pdo->prepare("
        SELECT dr_id
        FROM daily_reports
        WHERE hotel_id = :hotel_id
          AND report_date = :report_date
        LIMIT 1
    ");
    $stmt->execute([
        ':hotel_id'    => $hotel_id,
        ':report_date' => $report_date,
    ]);
    $exists = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($exists) {
        json_fail('Daily report for today already exists', 400);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO daily_reports
        (
            user_id,
            hotel_id,
            occ,
            arr,
            dep,
            rm_rev,
            tot_rev,
            adr,
            revpar,
            report_date,
            created_at
        )
        VALUES
        (
            :user_id,
            :hotel_id,
            :occ,
            :arr,
            :dep,
            :rm_rev,
            :tot_rev,
            :adr,
            :revpar,
            :report_date,
            NOW()
        )
    ");

    $stmt->execute([
        ':user_id'     => $user_id,
        ':hotel_id'    => $hotel_id,
        ':occ'         => $occ,
        ':arr'         => $arr,
        ':dep'         => $dep,
        ':rm_rev'      => $rm_rev,
        ':tot_rev'     => $tot_rev,
        ':adr'         => $adr,
        ':revpar'      => $revpar,
        ':report_date' => $report_date,
    ]);

    $dr_id = (int)$pdo->lastInsertId();

    notify_daily_report_created($pdo, $hotel_id, $dr_id, $auth_user_id, $report_date);

    $pdo->commit();

    json_ok([
        'dr_id'        => $dr_id,
        'user_id'      => $user_id,
        'hotel_id'     => $hotel_id,
        'occ'          => $occ,
        'arr'          => $arr,
        'dep'          => $dep,
        'rm_rev'       => $rm_rev,
        'tot_rev'      => $tot_rev,
        'adr'          => $adr,
        'revpar'       => $revpar,
        'report_date'  => $report_date,
        'created_at'   => date('Y-m-d H:i:s'),
    ], 'OK');

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_fail($e->getMessage(), 200);
}