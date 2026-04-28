<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../core/connect.php';
require_once __DIR__ . '/../core/main_gate.php';

try {
    // اختياري: فلاتر من الـ UI
    // ?active=1
    // ?group=DEFECT
    $where = [];
    $params = [];

    if (isset($_GET['active'])) {
        $where[] = "is_active = :active";
        $params[':active'] = (int)$_GET['active'];
    }

    if (isset($_GET['group']) && $_GET['group'] !== '') {
        $where[] = "reason_group = :grp";
        $params[':grp'] = (string)$_GET['group'];
    }

    $sql = "SELECT reason_id, reason_name, reason_group, is_active FROM reasons";
    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY reason_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'count'   => count($rows),
        'data'    => $rows
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
