<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

date_default_timezone_set('Africa/Cairo');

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

function normalize_datetime_string(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    try {
        $dt = new DateTime($value, new DateTimeZone('Africa/Cairo'));
        return $dt->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return null;
    }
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
    if (!is_array($data)) {
        json_fail('Invalid JSON body', 400);
    }

    $dr_id = (int)($data['dr_id'] ?? 0);
    if ($dr_id <= 0) {
        json_fail('Invalid dr_id', 400);
    }

    $stmt = $pdo->prepare("
        SELECT dr_id, user_id, hotel_id, report_date, created_at
        FROM daily_reports
        WHERE dr_id = :dr_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ");
    $stmt->execute([
        ':dr_id'    => $dr_id,
        ':hotel_id' => $hotel_id,
    ]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        json_fail('Daily report not found', 404);
    }

    $user_id = array_key_exists('user_id', $data)
        ? (int)($data['user_id'] ?? 0)
        : (int)$existing['user_id'];

    if ($user_id <= 0) {
        json_fail('Invalid user_id', 400);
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

    $occ     = array_key_exists('occ', $data) ? (float)($data['occ'] ?? 0) : null;
    $arr     = array_key_exists('arr', $data) ? (int)($data['arr'] ?? 0) : null;
    $dep     = array_key_exists('dep', $data) ? (int)($data['dep'] ?? 0) : null;
    $rm_rev  = array_key_exists('rm_rev', $data) ? (float)($data['rm_rev'] ?? 0) : null;
    $tot_rev = array_key_exists('tot_rev', $data) ? (float)($data['tot_rev'] ?? 0) : null;
    $adr     = array_key_exists('adr', $data) ? (float)($data['adr'] ?? 0) : null;
    $revpar  = array_key_exists('revpar', $data) ? (float)($data['revpar'] ?? 0) : null;

    if ($occ !== null && ($occ < 0 || $occ > 100)) {
        json_fail('Invalid occ', 400);
    }
    if ($arr !== null && $arr < 0) {
        json_fail('Invalid arr', 400);
    }
    if ($dep !== null && $dep < 0) {
        json_fail('Invalid dep', 400);
    }
    if ($rm_rev !== null && $rm_rev < 0) {
        json_fail('Invalid rm_rev', 400);
    }
    if ($tot_rev !== null && $tot_rev < 0) {
        json_fail('Invalid tot_rev', 400);
    }
    if ($adr !== null && $adr < 0) {
        json_fail('Invalid adr', 400);
    }
    if ($revpar !== null && $revpar < 0) {
        json_fail('Invalid revpar', 400);
    }

    $created_at = null;
    $report_date = strv($existing['report_date'] ?? '');

    if (array_key_exists('created_at', $data)) {
        $created_at = normalize_datetime_string(strv($data['created_at'] ?? ''));
        if ($created_at === null) {
            json_fail('Invalid created_at format', 400);
        }

        // report_date يتولد من created_at تلقائياً
        $report_date = substr($created_at, 0, 10);
    } elseif (array_key_exists('report_date', $data)) {
        $report_date = strv($data['report_date'] ?? '');
        if ($report_date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $report_date)) {
            json_fail('Invalid report_date format', 400);
        }
    }

    $fields = [];
    $params = [
        ':dr_id' => $dr_id,
        ':hotel_id' => $hotel_id,
    ];

    if (array_key_exists('user_id', $data)) {
        $fields[] = "user_id = :user_id";
        $params[':user_id'] = $user_id;
    }

    if (array_key_exists('occ', $data)) {
        $fields[] = "occ = :occ";
        $params[':occ'] = $occ;
    }

    if (array_key_exists('arr', $data)) {
        $fields[] = "arr = :arr";
        $params[':arr'] = $arr;
    }

    if (array_key_exists('dep', $data)) {
        $fields[] = "dep = :dep";
        $params[':dep'] = $dep;
    }

    if (array_key_exists('rm_rev', $data)) {
        $fields[] = "rm_rev = :rm_rev";
        $params[':rm_rev'] = $rm_rev;
    }

    if (array_key_exists('tot_rev', $data)) {
        $fields[] = "tot_rev = :tot_rev";
        $params[':tot_rev'] = $tot_rev;
    }

    if (array_key_exists('adr', $data)) {
        $fields[] = "adr = :adr";
        $params[':adr'] = $adr;
    }

    if (array_key_exists('revpar', $data)) {
        $fields[] = "revpar = :revpar";
        $params[':revpar'] = $revpar;
    }

    if (array_key_exists('created_at', $data)) {
        $fields[] = "created_at = :created_at";
        $params[':created_at'] = $created_at;
    }

    if (
        array_key_exists('created_at', $data) ||
        array_key_exists('report_date', $data)
    ) {
        $fields[] = "report_date = :report_date";
        $params[':report_date'] = $report_date;
    }

    if (empty($fields)) {
        json_fail('No fields to update', 400);
    }

    $sql = "
        UPDATE daily_reports
        SET " . implode(",\n            ", $fields) . "
        WHERE dr_id = :dr_id
          AND hotel_id = :hotel_id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    json_ok([
        'dr_id' => $dr_id,
        'report_date' => $report_date,
        'created_at' => $created_at,
        'updated_fields' => array_values(array_map(
            static function (string $field): string {
                $parts = explode('=', $field, 2);
                return trim($parts[0]);
            },
            $fields
        )),
    ], 'OK');

} catch (Throwable $e) {
    json_fail($e->getMessage(), 500);
}