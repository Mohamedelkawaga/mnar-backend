<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

$lang = strtolower(strv($_GET['lang'] ?? 'en'));
if (!in_array($lang, ['en', 'ar'], true)) {
    json_fail('Invalid lang (allowed: en, ar)', 400);
}

$hotel_id = (int)($auth_user['hotel_id'] ?? $auth_user['hotel']['hotel_id'] ?? 0);
if ($hotel_id <= 0) {
    json_fail('Unauthorized (missing hotel_id)', 401);
}

/**
 * IMPORTANT (as per current business rule):
 * - room_areas.dep_id is NOT tied to guest_requests.dep_id filter.
 * - We only use a fixed dep_id to fetch the "areas catalog" from room_areas.
 */
$areas_catalog_dep_id = 12;

try {

    // ----------------------------
    // DEPARTMENTS (for GM filter)
    // ----------------------------
    $stmtDeps = $pdo->prepare("
        SELECT dep_id, dep_name
        FROM departments
        WHERE (is_active = 1 OR is_active IS NULL)
        ORDER BY dep_name ASC
    ");
    $stmtDeps->execute();
    $departments = $stmtDeps->fetchAll(PDO::FETCH_ASSOC);

    // ----------------------------
    // AREAS (catalog) - fixed dep_id
    // ----------------------------
    $stmtAreas = $pdo->prepare("
        SELECT area_id, area_name
        FROM room_areas
        WHERE (hotel_id = :hid OR hotel_id IS NULL)
          AND dep_id = :dep_id
          AND (is_active = 1 OR is_active IS NULL)
        ORDER BY is_pinned DESC, sort_order ASC, area_name ASC
    ");
    $stmtAreas->execute([
        ':hid' => $hotel_id,
        ':dep_id' => $areas_catalog_dep_id,
    ]);
    $areas = $stmtAreas->fetchAll(PDO::FETCH_ASSOC);

    // ----------------------------
    // ROOMS (scoped to authenticated hotel)
    // include area_id so UI can filter rooms by selected area
    // ----------------------------
    $stmtRooms = $pdo->prepare("
        SELECT
            r.room_id,
            r.room_no,
            r.area_id,
            IFNULL(rt.type_name, '') AS type_name
        FROM rooms r
        LEFT JOIN room_types rt ON rt.type_id = r.type_id
        WHERE r.hotel_id = :hid
          AND (r.is_active = 1 OR r.is_active IS NULL)
        ORDER BY CAST(r.room_no AS UNSIGNED)
    ");
    $stmtRooms->execute([':hid' => $hotel_id]);
    $rooms = $stmtRooms->fetchAll(PDO::FETCH_ASSOC);

    // ----------------------------
    // REASONS (language-aware)
    // NOTE: default_department_id is intentionally NOT returned here,
    // because GM search must rely on guest_requests.dep_id (actual value).
    // ----------------------------
    $orderBy = ($lang === 'ar') ? 'reason_name_ar' : 'reason_name_en';
    $stmtReasons = $pdo->query("
        SELECT
            reason_id,
            reason_name_en,
            reason_name_ar,
            reason_group
        FROM reasons
        WHERE (is_active = 1 OR is_active IS NULL)
        ORDER BY {$orderBy} ASC
    ");

    $reasonsRaw = $stmtReasons->fetchAll(PDO::FETCH_ASSOC);
    $reasons = [];

    foreach ($reasonsRaw as $r) {
        $name = ($lang === 'ar') ? strv($r['reason_name_ar'] ?? '') : strv($r['reason_name_en'] ?? '');
        if ($name === '') {
            $name = strv($r['reason_name_en'] ?? $r['reason_name_ar'] ?? '');
        }

        $reasons[] = [
            'reason_id' => (int)$r['reason_id'],
            'reason_name' => $name,
            'reason_name_en' => strv($r['reason_name_en'] ?? ''),
            'reason_name_ar' => strv($r['reason_name_ar'] ?? ''),
            'reason_group' => strv($r['reason_group'] ?? ''),
        ];
    }

    json_ok([
        'lang' => $lang,
        'areas_catalog_dep_id' => $areas_catalog_dep_id,
        'departments' => $departments,
        'areas' => $areas,
        'rooms' => $rooms,
        'reasons' => $reasons,
    ]);

} catch (Throwable $e) {
    // Keep response consistent with existing style
    json_fail('Server error', 500);
}
