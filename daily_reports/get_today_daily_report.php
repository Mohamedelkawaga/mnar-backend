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

function read_json_body(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        $cached = [];
        return $cached;
    }

    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

function input_param(string $key)
{
    if (isset($_GET[$key])) return $_GET[$key];
    if (isset($_POST[$key])) return $_POST[$key];
    $json = read_json_body();
    return $json[$key] ?? null;
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $lang = strtolower(strv(input_param('lang') ?? 'en'));
    if ($lang !== 'ar' && $lang !== 'en') {
        $lang = 'en';
    }
date_default_timezone_set('Africa/Cairo');
    $today = date('Y-m-d');

    $sql = "
        SELECT
            dr.dr_id,
            dr.user_id,
            dr.hotel_id,
            dr.occ,
            dr.arr,
            dr.dep,
            dr.rm_rev,
            dr.tot_rev,
            dr.adr,
            dr.revpar,
            dr.report_date,
            dr.created_at,

            u.full_name AS created_by_name,
            pos.position_name AS created_by_position,
            dep.dep_name AS created_by_department,

            IFNULL(att.attachments_count, 0) AS attachments_count

        FROM daily_reports dr
        LEFT JOIN users u
            ON u.user_id = dr.user_id

        LEFT JOIN users_departments ud
            ON ud.user_id = dr.user_id
           AND ud.hotel_id = dr.hotel_id
           AND ud.is_primary = 1

        LEFT JOIN positions pos
            ON pos.position_id = ud.position_id

        LEFT JOIN departments dep
            ON dep.dep_id = ud.dep_id

        LEFT JOIN (
            SELECT entity_id, COUNT(*) AS attachments_count
            FROM attachments
            WHERE entity_type = 'DAILY_REPORT'
              AND is_deleted = 0
            GROUP BY entity_id
        ) att ON att.entity_id = dr.dr_id

        WHERE dr.hotel_id = :hotel_id
          AND dr.report_date = :today
        ORDER BY dr.dr_id DESC
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':hotel_id' => $hotel_id,
        ':today' => $today,
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_ok(null, 'NO_REPORT_FOR_TODAY');
    }

    $dr_id = (int)($row['dr_id'] ?? 0);

    $sqlAtt = "
        SELECT
            a.entity_id,
            a.attachment_id,
            a.original_name,
            a.stored_name,
            a.file_path,
            a.thumb_path,
            a.mime_type,
            a.file_ext,
            a.file_size,
            a.uploaded_at,
            a.uploaded_by,
            u.full_name AS uploaded_by_name
        FROM attachments a
        LEFT JOIN users u
            ON u.user_id = a.uploaded_by
        WHERE a.entity_type = 'DAILY_REPORT'
          AND a.is_deleted = 0
          AND a.entity_id = :dr_id
        ORDER BY a.uploaded_at DESC, a.attachment_id DESC
    ";

    $stmtAtt = $pdo->prepare($sqlAtt);
    $stmtAtt->execute([
        ':dr_id' => $dr_id,
    ]);

    $attRows = $stmtAtt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $attachments = [];
    foreach ($attRows as $a) {
        $attachments[] = [
            'attachment_id'    => isset($a['attachment_id']) ? (int)$a['attachment_id'] : null,
            'original_name'    => $a['original_name'] ?? null,
            'stored_name'      => $a['stored_name'] ?? null,
            'file_path'        => $a['file_path'] ?? null,
            'thumb_path'       => $a['thumb_path'] ?? null,
            'mime_type'        => $a['mime_type'] ?? null,
            'file_ext'         => $a['file_ext'] ?? null,
            'file_size'        => isset($a['file_size']) ? (int)$a['file_size'] : 0,
            'uploaded_at'      => $a['uploaded_at'] ?? null,
            'uploaded_by'      => isset($a['uploaded_by']) ? (int)$a['uploaded_by'] : null,
            'uploaded_by_name' => $a['uploaded_by_name'] ?? null,
        ];
    }

    $row['attachments_list'] = $attachments;
    $row['images_count'] = (int)($row['attachments_count'] ?? 0);

    json_ok($row);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}