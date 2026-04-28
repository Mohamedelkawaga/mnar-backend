<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/response.php';
require_once __DIR__ . '/../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

$lang = strtolower(strv($_GET['lang'] ?? 'en'));
if (!in_array($lang, ['en', 'ar'], true)) {
    json_fail('Invalid lang (allowed: en, ar)');
}

$hotel_id = (int)($auth_user['hotel_id'] ?? $auth_user['hotel']['hotel_id'] ?? 0);
if ($hotel_id <= 0) {
    json_fail('Unauthorized (missing hotel_id)');
}

try {
    // ROOMS (scoped to authenticated hotel)
    $stmtRooms = $pdo->prepare("
        SELECT r.room_id, r.room_no AS room_number, r.room_no, rt.type_name
        FROM rooms r
        INNER JOIN room_types rt ON rt.type_id = r.type_id
        WHERE r.hotel_id = :hid AND (r.is_active = 1 OR r.is_active IS NULL)
        ORDER BY CAST(r.room_no AS UNSIGNED)
    ");
    $stmtRooms->execute([':hid' => $hotel_id]);
    $rooms = $stmtRooms->fetchAll(PDO::FETCH_ASSOC);

    // REASONS (language-aware)
    // After migration:
    // - reason_name_en, reason_name_ar, reason_group, default_department_id
    $orderBy = ($lang === 'ar') ? 'reason_name_ar' : 'reason_name_en';

    $stmtReasons = $pdo->query("
        SELECT
            reason_id,
            reason_name_en,
            reason_name_ar,
            reason_group,
            default_department_id
        FROM reasons
        WHERE (is_active = 1 OR is_active IS NULL)
        ORDER BY {$orderBy} ASC
    ");
    $reasonsRaw = $stmtReasons->fetchAll(PDO::FETCH_ASSOC);

    $reasons = [];
    foreach ($reasonsRaw as $r) {
        $name = ($lang === 'ar') ? strv($r['reason_name_ar'] ?? '') : strv($r['reason_name_en'] ?? '');
        if ($name === '') {
            // Fallback to English if Arabic is missing, or vice versa
            $name = strv($r['reason_name_en'] ?? $r['reason_name_ar'] ?? '');
        }

        $reasons[] = [
            'reason_id' => (int)$r['reason_id'],
            'reason_name' => $name,
            'reason_name_en' => strv($r['reason_name_en'] ?? ''),
            'reason_name_ar' => strv($r['reason_name_ar'] ?? ''),
            'reason_group' => strv($r['reason_group'] ?? ''),
            'default_department_id' => isset($r['default_department_id']) ? (int)$r['default_department_id'] : null,
        ];
    }

    // DEPARTMENTS
    $stmtDeps = $pdo->query("
        SELECT dep_id, dep_name
        FROM departments
        WHERE (is_active = 1 OR is_active IS NULL)
        ORDER BY dep_name ASC
    ");
    $departments = $stmtDeps->fetchAll(PDO::FETCH_ASSOC);

    json_ok([
        'lang' => $lang,
        'rooms' => $rooms,
        'reasons' => $reasons,
        'departments' => $departments,
    ]);
} catch (Throwable $e) {
    echo json_fail('Server error');
}
