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
        'departments' => $departments,
    ]);
} catch (Throwable $e) {
    echo json_fail('Server error');
}
