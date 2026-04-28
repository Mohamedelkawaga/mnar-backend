<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_required.php';

function strv($v): string {
    return trim((string)($v ?? ''));
}

function read_json_body(): array {
    static $cached = null;
    if ($cached !== null) return $cached;

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        $cached = [];
        return $cached;
    }

    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

function input_param(string $key) {
    if (isset($_GET[$key])) return $_GET[$key];
    if (isset($_POST[$key])) return $_POST[$key];
    $json = read_json_body();
    return $json[$key] ?? null;
}

function int_param(string $key): int {
    $v = strv(input_param($key));
    if ($v === '' || !ctype_digit($v)) return 0;
    return (int)$v;
}

function validate_date_ymd(string $v): bool {
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
}

function days_between(string $fromYmd, string $toYmd): int {
    try {
        $a = new DateTime($fromYmd);
        $b = new DateTime($toYmd);
        $diff = $a->diff($b);
        return (int)$diff->format('%a');
    } catch (Throwable $e) {
        return 0;
    }
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? 0);
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    // lang (optional)
    $lang = strtolower(strv(input_param('lang') ?? 'en'));
    if ($lang !== 'ar' && $lang !== 'en') $lang = 'en';

    // Filters (same as search) - all optional
    $dep_id    = int_param('dep_id');
    $room_id   = int_param('room_id');
    $area_id   = int_param('area_id');
    $reason_id = int_param('reason_id');
    $req_id    = int_param('req_id');

    $date_from = strv(input_param('date_from')); // YYYY-MM-DD
    $date_to   = strv(input_param('date_to'));   // YYYY-MM-DD

    if ($date_from !== '' && !validate_date_ymd($date_from)) {
        json_fail('Invalid date_from format, expected YYYY-MM-DD', 400);
    }
    if ($date_to !== '' && !validate_date_ymd($date_to)) {
        json_fail('Invalid date_to format, expected YYYY-MM-DD', 400);
    }

    // Default date range if not provided (safe default: last 7 days)
    if ($date_from === '' && $date_to === '') {
        $date_to = date('Y-m-d');
        $date_from = date('Y-m-d', strtotime('-6 days'));
    } elseif ($date_from === '' && $date_to !== '') {
        // if only date_to -> last 7 days ending at date_to
        $date_from = date('Y-m-d', strtotime($date_to . ' -6 days'));
    } elseif ($date_from !== '' && $date_to === '') {
        $date_to = date('Y-m-d');
    }

    // status (optional)
    $status_in = strtoupper(strv(input_param('status')));
    $status_map = [
        'PENDING'   => 'PENDING',
        'LATE'      => 'LATE',
        'DONE'      => 'DONE',
        'CANCELED'  => 'CANCELED',
        'CANCELLED' => 'CANCELED',
        ''          => '',
    ];
    if (!isset($status_map[$status_in])) {
        json_fail('Invalid status', 400);
    }
    $status_db = $status_map[$status_in];

    // final_status (optional)
    $final_in = strtoupper(strv(input_param('final_status')));
    if ($final_in !== '') {
        $allowed_final = ['IN_TIME', 'LATE', 'CANCELED'];
        if (!in_array($final_in, $allowed_final, true)) {
            json_fail('Invalid final_status', 400);
        }
    }

    // grouping: AUTO/DAILY/WEEKLY
    $grouping_in = strtoupper(strv(input_param('grouping') ?? 'AUTO'));
    if (!in_array($grouping_in, ['AUTO', 'DAILY', 'WEEKLY'], true)) {
        $grouping_in = 'AUTO';
    }

    $spanDays = days_between($date_from, $date_to);
    $grouping = $grouping_in;

    if ($grouping_in === 'AUTO') {
        // auto switch to weekly if range is large
        $grouping = ($spanDays > 45) ? 'WEEKLY' : 'DAILY';
    }

    // WHERE builder
    $where = [];
    $params = [
        ':hotel_id' => $hotel_id,
    ];

    $where[] = "gr.hotel_id = :hotel_id";

    if ($dep_id > 0) {
        $where[] = "gr.dep_id = :dep_id";
        $params[':dep_id'] = $dep_id;
    }

    if ($req_id > 0) {
        $where[] = "gr.req_id = :req_id";
        $params[':req_id'] = $req_id;
    } else {
        if ($status_db !== '') {
            $where[] = "gr.status = :status";
            $params[':status'] = $status_db;
        }

        if ($final_in !== '') {
            $where[] = "gr.final_status = :final_status";
            $params[':final_status'] = $final_in;
        }

        if ($room_id > 0) {
            $where[] = "gr.room_id = :room_id";
            $params[':room_id'] = $room_id;
        }

        if ($reason_id > 0) {
            $where[] = "gr.reason_id = :reason_id";
            $params[':reason_id'] = $reason_id;
        }
    }

    // Date range on created_at (dashboard timeline)
    $where[] = "gr.created_at BETWEEN :date_from_start AND :date_to_end";
    $params[':date_from_start'] = $date_from . ' 00:00:00';
    $params[':date_to_end']     = $date_to . ' 23:59:59';

    $where_sql = 'WHERE ' . implode("\n            AND ", $where);

    // Need JOIN rooms for area filter
    $join_rooms = "LEFT JOIN rooms r ON r.room_id = gr.room_id";
    if ($area_id > 0) {
        $where_sql .= "\n            AND r.area_id = :area_id";
        $params[':area_id'] = $area_id;
    }

    // ----------------------------
    // Cards totals
    // ----------------------------
    
    // ----------------------------
    // Cards totals (Legacy + V2)
    // ----------------------------
    $sqlTotal = "
        SELECT
            COUNT(*) AS total,

            -- Open (operational)
            SUM(
    CASE 
        WHEN gr.status = 'PENDING'
         AND NOW() <= DATE_ADD(gr.created_at, INTERVAL gr.sla_minutes MINUTE)
        THEN 1 ELSE 0
    END
) AS open_pending,
          SUM(
    CASE 
        WHEN gr.status = 'PENDING'
         AND NOW() > DATE_ADD(gr.created_at, INTERVAL gr.sla_minutes MINUTE)
        THEN 1 ELSE 0
    END
) AS open_late,
            SUM(CASE WHEN gr.status IN ('PENDING','LATE') THEN 1 ELSE 0 END) AS open_total,

            -- Closed: for GM dashboard we consider CLOSED = DONE only (per agreed option B)
            SUM(CASE WHEN gr.status = 'DONE' THEN 1 ELSE 0 END) AS done_total,
            SUM(CASE WHEN gr.status = 'DONE' AND gr.final_status = 'IN_TIME' THEN 1 ELSE 0 END) AS done_in_time,
            SUM(CASE WHEN gr.status = 'DONE' AND gr.final_status = 'LATE' THEN 1 ELSE 0 END) AS done_late,

            -- Canceled (kept separate)
            SUM(CASE WHEN gr.status = 'CANCELED' THEN 1 ELSE 0 END) AS canceled_total

        FROM guest_requests gr
        $join_rooms
        $where_sql
    ";

    $stmtT = $pdo->prepare($sqlTotal);
    $stmtT->execute($params);
    $cardsRow = $stmtT->fetch(PDO::FETCH_ASSOC) ?: [];

    // Legacy cards (keep for backward compatibility with existing Flutter)
    $cards = [
        'total'    => (int)($cardsRow['total'] ?? 0),
        'done'     => (int)($cardsRow['done_total'] ?? 0),
        'pending'  => (int)($cardsRow['open_pending'] ?? 0),
        'late'     => (int)($cardsRow['open_late'] ?? 0), // OPEN LATE only
        'canceled' => (int)($cardsRow['canceled_total'] ?? 0),
    ];

    // V2 cards (operational truth)
    $done_total = (int)($cardsRow['done_total'] ?? 0);
    $done_in_time = (int)($cardsRow['done_in_time'] ?? 0);

    $cards2 = [
        'total'         => (int)($cardsRow['total'] ?? 0),

        'open_total'    => (int)($cardsRow['open_total'] ?? 0),
        'open_pending'  => (int)($cardsRow['open_pending'] ?? 0),
        'open_late'     => (int)($cardsRow['open_late'] ?? 0),

        // closed_total = DONE only (option B)
        'closed_total'  => $done_total,

        'done_total'    => $done_total,
        'done_in_time'  => $done_in_time,
        'done_late'     => (int)($cardsRow['done_late'] ?? 0),

        'canceled_total'=> (int)($cardsRow['canceled_total'] ?? 0),

        // handy KPI
        'sla_on_time_rate' => ($done_total > 0) ? round(($done_in_time / $done_total) * 100, 2) : 0.0,
    ];

    // ----------------------------
    // Previous period (same span) - for delta comparisons
    // ----------------------------
    $rangeDays = days_between($date_from, $date_to) + 1; // inclusive
    if ($rangeDays < 1) $rangeDays = 1;

    $prev_to = date('Y-m-d', strtotime($date_from . ' -1 day'));
    $prev_from = date('Y-m-d', strtotime($prev_to . ' -' . ($rangeDays - 1) . ' days'));

    $paramsPrev = $params;
    $paramsPrev[':date_from_start'] = $prev_from . ' 00:00:00';
    $paramsPrev[':date_to_end']     = $prev_to   . ' 23:59:59';

    $stmtTP = $pdo->prepare($sqlTotal);
    $stmtTP->execute($paramsPrev);
    $prevRow = $stmtTP->fetch(PDO::FETCH_ASSOC) ?: [];

    $prev_done_total = (int)($prevRow['done_total'] ?? 0);
    $prev_done_in_time = (int)($prevRow['done_in_time'] ?? 0);

    $cards_prev2 = [
        'total'         => (int)($prevRow['total'] ?? 0),

        'open_total'    => (int)($prevRow['open_total'] ?? 0),
        'open_pending'  => (int)($prevRow['open_pending'] ?? 0),
        'open_late'     => (int)($prevRow['open_late'] ?? 0),

        'closed_total'  => $prev_done_total,

        'done_total'    => $prev_done_total,
        'done_in_time'  => $prev_done_in_time,
        'done_late'     => (int)($prevRow['done_late'] ?? 0),

        'canceled_total'=> (int)($prevRow['canceled_total'] ?? 0),

        'sla_on_time_rate' => ($prev_done_total > 0) ? round(($prev_done_in_time / $prev_done_total) * 100, 2) : 0.0,
    ];

    $cards_delta2 = [
        'total'        => $cards2['total'] - $cards_prev2['total'],
        'open_total'   => $cards2['open_total'] - $cards_prev2['open_total'],
        'open_pending' => $cards2['open_pending'] - $cards_prev2['open_pending'],
        'open_late'    => $cards2['open_late'] - $cards_prev2['open_late'],

        'closed_total' => $cards2['closed_total'] - $cards_prev2['closed_total'],

        'done_total'   => $cards2['done_total'] - $cards_prev2['done_total'],
        'done_in_time' => $cards2['done_in_time'] - $cards_prev2['done_in_time'],
        'done_late'    => $cards2['done_late'] - $cards_prev2['done_late'],

        'canceled_total' => $cards2['canceled_total'] - $cards_prev2['canceled_total'],

        'sla_on_time_rate' => round($cards2['sla_on_time_rate'] - $cards_prev2['sla_on_time_rate'], 2),
    ];


    // ----------------------------
    // By status
    // ----------------------------
    $sqlByStatus = "
        SELECT gr.status AS k, COUNT(*) AS c
        FROM guest_requests gr
        $join_rooms
        $where_sql
        GROUP BY gr.status
        ORDER BY c DESC
    ";
    $stmtS = $pdo->prepare($sqlByStatus);
    $stmtS->execute($params);
    $byStatusRows = $stmtS->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $by_status = [];
    foreach ($byStatusRows as $r0) {
        $by_status[] = [
            'key' => (string)($r0['k'] ?? ''),
            'count' => (int)($r0['c'] ?? 0),
        ];
    }

    // ----------------------------
    // By final_status
    // ----------------------------
    $sqlByFinal = "
        SELECT IFNULL(gr.final_status, '') AS k, COUNT(*) AS c
        FROM guest_requests gr
        $join_rooms
        $where_sql
        GROUP BY gr.final_status
        ORDER BY c DESC
    ";
    $stmtF = $pdo->prepare($sqlByFinal);
    $stmtF->execute($params);
    $byFinalRows = $stmtF->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $by_final_status = [];
    foreach ($byFinalRows as $r0) {
        $k = (string)($r0['k'] ?? '');
        if ($k === '') $k = 'UNKNOWN';
        $by_final_status[] = [
            'key' => $k,
            'count' => (int)($r0['c'] ?? 0),
        ];
    }
    // ----------------------------
    // By department (GM comparison)
    // ----------------------------
    $sqlByDep = "
        SELECT
            gr.dep_id AS dep_id,
            IFNULL(d.dep_name, '') AS dep_name,

            COUNT(*) AS total,

            SUM(CASE WHEN gr.status = 'PENDING' THEN 1 ELSE 0 END) AS open_pending,
            SUM(
    CASE 
        WHEN gr.status = 'PENDING'
         AND NOW() > DATE_ADD(gr.created_at, INTERVAL gr.sla_minutes MINUTE)
        THEN 1 ELSE 0
    END
) AS open_late,

            SUM(CASE WHEN gr.status = 'DONE' THEN 1 ELSE 0 END) AS done_total,
            SUM(CASE WHEN gr.status = 'DONE' AND gr.final_status = 'IN_TIME' THEN 1 ELSE 0 END) AS done_in_time,
            SUM(CASE WHEN gr.status = 'DONE' AND gr.final_status = 'LATE' THEN 1 ELSE 0 END) AS done_late

        FROM guest_requests gr
        LEFT JOIN departments d ON d.dep_id = gr.dep_id
        $join_rooms
        $where_sql
        GROUP BY gr.dep_id
        ORDER BY total DESC, dep_name ASC
    ";

    $stmtD = $pdo->prepare($sqlByDep);
    $stmtD->execute($params);
    $depRows = $stmtD->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $by_department = [];
    foreach ($depRows as $dr) {
        $by_department[] = [
            'dep_id' => (int)($dr['dep_id'] ?? 0),
            'dep_name' => (string)($dr['dep_name'] ?? ''),
            'total' => (int)($dr['total'] ?? 0),

            'open_pending' => (int)($dr['open_pending'] ?? 0),
            'open_late' => (int)($dr['open_late'] ?? 0),

            'done_total' => (int)($dr['done_total'] ?? 0),
            'done_in_time' => (int)($dr['done_in_time'] ?? 0),
            'done_late' => (int)($dr['done_late'] ?? 0),
        ];
    }



    // ----------------------------
    // Series (timeline)
    // ----------------------------
    if ($grouping === 'WEEKLY') {
        // YEARWEEK(...,1) => ISO week
        $sqlSeries = "
            SELECT
                MIN(DATE(gr.created_at)) AS d,
                COUNT(*) AS c
            FROM guest_requests gr
            $join_rooms
            $where_sql
            GROUP BY YEARWEEK(gr.created_at, 1)
            ORDER BY d ASC
        ";
        $stmtSer = $pdo->prepare($sqlSeries);
        $stmtSer->execute($params);
        $seriesRows = $stmtSer->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
        // DAILY
        $sqlSeries = "
            SELECT
                DATE(gr.created_at) AS d,
                COUNT(*) AS c
            FROM guest_requests gr
            $join_rooms
            $where_sql
            GROUP BY DATE(gr.created_at)
            ORDER BY d ASC
        ";
        $stmtSer = $pdo->prepare($sqlSeries);
        $stmtSer->execute($params);
        $seriesRows = $stmtSer->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $series = [];
    foreach ($seriesRows as $sr) {
        $series[] = [
            'date' => (string)($sr['d'] ?? ''),
            'count' => (int)($sr['c'] ?? 0),
        ];
    }

    json_ok([
        'grouping' => $grouping,
        'range' => [
            'date_from' => $date_from,
            'date_to' => $date_to,
        ],
        'range_prev' => [
            'date_from' => $prev_from,
            'date_to' => $prev_to,
        ],

        // Legacy cards (for existing UI)
        'cards' => $cards,

        // V2: operational truth + SLA
        'cards2' => $cards2,
        'cards_prev2' => $cards_prev2,
        'cards_delta2' => $cards_delta2,

        'by_status' => $by_status,
        'by_final_status' => $by_final_status,

        // GM comparison: departments
        'by_department' => $by_department,

        'series' => $series,
    ]);
} catch (Throwable $e) {
    json_fail('Server error', 500);
}

