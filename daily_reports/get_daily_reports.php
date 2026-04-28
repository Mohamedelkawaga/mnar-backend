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
    // hotel/user are taken ONLY from token
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $lang = strtolower(strv(input_param('lang') ?? 'en'));
    if ($lang !== 'ar' && $lang !== 'en') {
        $lang = 'en';
    }

    // Optional filters
    $dr_id = (int)(input_param('dr_id') ?? 0);
    $filter_user_id = (int)(input_param('user_id') ?? 0);

    $day  = strv(input_param('day') ?? '');
    $from = strv(input_param('from') ?? '');
    $to   = strv(input_param('to') ?? '');

    $limit  = (int)(input_param('limit') ?? 7);
    $offset = (int)(input_param('offset') ?? 0);

    if ($limit <= 0 || $limit > 50) {
        $limit = 7;
    }
    if ($offset < 0) {
        $offset = 0;
    }

    if ($day !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        json_fail('Invalid day format, expected YYYY-MM-DD', 400);
    }
    if ($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        json_fail('Invalid from format, expected YYYY-MM-DD', 400);
    }
    if ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        json_fail('Invalid to format, expected YYYY-MM-DD', 400);
    }

    $params = [
        ':hotel_id' => $hotel_id,
    ];

    $dr_id_where = '';
    $user_where  = '';
    $day_where   = '';
    $from_where  = '';
    $to_where    = '';

    if ($dr_id > 0) {
        $dr_id_where = "AND dr.dr_id = :dr_id";
        $params[':dr_id'] = $dr_id;
    }

    if ($filter_user_id > 0) {
        $user_where = "AND dr.user_id = :filter_user_id";
        $params[':filter_user_id'] = $filter_user_id;
    }

    if ($day !== '') {
        $day_where = "AND dr.report_date = :day";
        $params[':day'] = $day;
    }

    if ($from !== '') {
        $from_where = "AND dr.report_date >= :from_date";
        $params[':from_date'] = $from;
    }

    if ($to !== '') {
        $to_where = "AND dr.report_date <= :to_date";
        $params[':to_date'] = $to;
    }

    // -------------------------------------------------
    // Count query
    // -------------------------------------------------
    $sqlCount = "
        SELECT COUNT(*) AS total_count
        FROM daily_reports dr
        WHERE dr.hotel_id = :hotel_id
        {{DR_ID_WHERE}}
        {{USER_WHERE}}
        {{DAY_WHERE}}
        {{FROM_WHERE}}
        {{TO_WHERE}}
    ";

    $sqlCount = str_replace('{{DR_ID_WHERE}}', $dr_id_where, $sqlCount);
    $sqlCount = str_replace('{{USER_WHERE}}', $user_where, $sqlCount);
    $sqlCount = str_replace('{{DAY_WHERE}}', $day_where, $sqlCount);
    $sqlCount = str_replace('{{FROM_WHERE}}', $from_where, $sqlCount);
    $sqlCount = str_replace('{{TO_WHERE}}', $to_where, $sqlCount);

    $stmtCount = $pdo->prepare($sqlCount);
    $stmtCount->execute($params);
    $total_count = (int)($stmtCount->fetchColumn() ?? 0);

    // -------------------------------------------------
    // Main query
    // -------------------------------------------------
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
        {{DR_ID_WHERE}}
        {{USER_WHERE}}
        {{DAY_WHERE}}
        {{FROM_WHERE}}
        {{TO_WHERE}}

        ORDER BY dr.report_date DESC, dr.created_at DESC, dr.dr_id DESC
        LIMIT :limit OFFSET :offset
    ";

    $sql = str_replace('{{DR_ID_WHERE}}', $dr_id_where, $sql);
    $sql = str_replace('{{USER_WHERE}}', $user_where, $sql);
    $sql = str_replace('{{DAY_WHERE}}', $day_where, $sql);
    $sql = str_replace('{{FROM_WHERE}}', $from_where, $sql);
    $sql = str_replace('{{TO_WHERE}}', $to_where, $sql);

    $params[':limit'] = $limit;
    $params[':offset'] = $offset;

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        if ($key === ':limit' || $key === ':offset') {
            $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value);
        }
    }

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (empty($rows)) {
        json_ok([
            'data'        => [],
            'limit'       => $limit,
            'offset'      => $offset,
            'count'       => 0,
            'total_count' => $total_count,
            'has_more'    => 0,
        ]);
    }

    // -------------------------------------------
    // Load ALL attachments for current page reports
    // Based on:
    // entity_type = DAILY_REPORT
    // entity_id   = dr_id
    // -------------------------------------------
    $drIds = array_values(array_unique(array_map(static function ($r) {
        return (int)($r['dr_id'] ?? 0);
    }, $rows)));

    $in = implode(',', array_fill(0, count($drIds), '?'));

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
          AND a.entity_id IN ($in)
        ORDER BY a.entity_id ASC, a.uploaded_at DESC, a.attachment_id DESC
    ";

    $stmtAtt = $pdo->prepare($sqlAtt);
    $stmtAtt->execute($drIds);
    $attRows = $stmtAtt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $byDr = [];
    foreach ($attRows as $a) {
        $rid = (int)($a['entity_id'] ?? 0);
        if (!isset($byDr[$rid])) {
            $byDr[$rid] = [];
        }

        $byDr[$rid][] = [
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

    foreach ($rows as &$row) {
        $rid = (int)($row['dr_id'] ?? 0);
        $list = $byDr[$rid] ?? [];

        $row['attachments_list'] = $list;

        // Backward compatibility
        $row['images_count'] = (int)($row['attachments_count'] ?? 0);
    }
    unset($row);

    $count = count($rows);
    $has_more = (($offset + $count) < $total_count) ? 1 : 0;

    json_ok([
        'data'        => $rows,
        'limit'       => $limit,
        'offset'      => $offset,
        'count'       => $count,
        'total_count' => $total_count,
        'has_more'    => $has_more,
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}