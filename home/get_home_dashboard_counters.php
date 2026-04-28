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

function _s($v): string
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
    if (!is_string($raw) || trim($raw) === '') {
        $cached = [];
        return $cached;
    }

    $json = json_decode($raw, true);
    $cached = is_array($json) ? $json : [];
    return $cached;
}

function input_param(string $key)
{
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }
    if (array_key_exists($key, $_POST)) {
        return $_POST[$key];
    }

    $json = read_json_body();
    return $json[$key] ?? null;
}

function normalize_role(string $role): string
{
    $role = strtoupper(trim($role));
    $role = str_replace(['-', ' '], '_', $role);
    return $role;
}

function is_gm_role(string $role): bool
{
    $role = normalize_role($role);
    return in_array($role, ['GM', 'GENERAL_MANAGER'], true);
}

function is_manager_role(string $role): bool
{
    $role = normalize_role($role);
    return $role === 'MANAGER';
}

function is_hotel_admin_role(string $role): bool
{
    $role = normalize_role($role);
    return $role === 'HOTEL_ADMIN';
}

function is_manager_instruction_allowed_role(string $role): bool
{
    return is_gm_role($role) || is_manager_role($role);
}

function build_placeholders(int $count): string
{
    if ($count <= 0) {
        throw new InvalidArgumentException('Invalid placeholders count');
    }

    return implode(',', array_fill(0, $count, '?'));
}

function fetch_count(PDO $pdo, string $sql, array $params): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function fetch_user_role(PDO $pdo, int $user_id): string
{
    $stmt = $pdo->prepare("
        SELECT role
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$user_id]);

    return normalize_role((string)($stmt->fetchColumn() ?: ''));
}

function fetch_user_department_ids(PDO $pdo, int $hotel_id, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT dep_id
        FROM users_departments
        WHERE hotel_id = ?
          AND user_id = ?
        ORDER BY dep_id ASC
    ");
    $stmt->execute([$hotel_id, $user_id]);

    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $rows = array_values(array_unique(array_map('intval', $rows)));

    return array_values(array_filter($rows, static fn($id) => $id > 0));
}

function fetch_user_department_ids_gt1(PDO $pdo, int $hotel_id, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT dep_id
        FROM users_departments
        WHERE hotel_id = ?
          AND user_id = ?
          AND dep_id > 1
        ORDER BY dep_id ASC
    ");
    $stmt->execute([$hotel_id, $user_id]);

    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $rows = array_values(array_unique(array_map('intval', $rows)));

    return array_values(array_filter($rows, static fn($id) => $id > 1));
}

function user_belongs_to_department(array $dep_ids, int $dep_id): bool
{
    return in_array($dep_id, $dep_ids, true);
}

function build_guest_requests_scope(int $selected_dep_id, string $role, array $allowed_dep_ids): array
{
    if ($selected_dep_id <= 0) {
        json_fail('dep_id is required', 400);
    }

    if ($selected_dep_id === 1) {
        if (is_gm_role($role)) {
            return [
                'sql' => '',
                'params' => [],
            ];
        }

        if (empty($allowed_dep_ids)) {
            return [
                'sql' => ' AND 1 = 0 ',
                'params' => [],
            ];
        }

        $ph = build_placeholders(count($allowed_dep_ids));

        return [
            'sql' => " AND gr.dep_id IN ($ph) ",
            'params' => $allowed_dep_ids,
        ];
    }

    if (!is_gm_role($role) && !in_array($selected_dep_id, $allowed_dep_ids, true)) {
        json_fail('Unauthorized department', 403);
    }

    return [
        'sql' => ' AND gr.dep_id = ? ',
        'params' => [$selected_dep_id],
    ];
}

function build_handover_scope(int $selected_dep_id, string $role, array $allowed_dep_ids): array
{
    if ($selected_dep_id <= 0) {
        json_fail('dep_id is required', 400);
    }

    if ($selected_dep_id === 1) {
        if (is_gm_role($role)) {
            return [
                'sql' => '',
                'params' => [],
            ];
        }

        if (empty($allowed_dep_ids)) {
            return [
                'sql' => ' AND 1 = 0 ',
                'params' => [],
            ];
        }

        $ph = build_placeholders(count($allowed_dep_ids));

        return [
            'sql' => " AND ht.dep_id IN ($ph) ",
            'params' => $allowed_dep_ids,
        ];
    }

    if (!is_gm_role($role) && !in_array($selected_dep_id, $allowed_dep_ids, true)) {
        json_fail('Unauthorized department', 403);
    }

    return [
        'sql' => ' AND ht.dep_id = ? ',
        'params' => [$selected_dep_id],
    ];
}

function zero_guest_requests_payload(): array
{
    return [
        'to_my_department' => [
            'pending' => 0,
            'late' => 0,
            'done_total_today' => 0,
            'done_in_time_today' => 0,
            'done_late_today' => 0,
        ],
        'i_created' => [
            'pending' => 0,
            'late' => 0,
            'done_total_today' => 0,
            'done_in_time_today' => 0,
            'done_late_today' => 0,
        ],
        'my_assignments' => [
            'pending' => 0,
            'late' => 0,
            'done_total_today' => 0,
            'done_in_time_today' => 0,
            'done_late_today' => 0,
        ],
    ];
}

function zero_home_dashboard_payload(): array
{
    return [
        'guest_requests' => zero_guest_requests_payload(),
        'handover' => [
            'to_my_department' => [
                'open' => 0,
                'late' => 0,
                'done_today' => 0,
            ],
            'created_by_me' => 0,
            'done_by_me_today' => 0,
            'my_assignments' => 0,
        ],
        'manager_instructions' => [
            'new_active_instructions' => 0,
            'unread_instructions' => 0,
            'attachments_count' => 0,
            'un_acked_instructions' => 0,
        ],
        'department_instructions' => [
            'new_active_instructions' => 0,
            'unread_instructions' => 0,
            'attachments_count' => 0,
            'un_acked_instructions' => 0,
        ],
        'complaints' => [
            'complaints_today' => 0,
            'open_unreviewed_complaints' => 0,
            'in_progress_complaints' => 0,
            'closed_today_complaints' => 0,
        ],
        'internal_requests' => [
            'department_open_requests_count' => 0,
            'created_requests_open_count' => 0,
            'created_requests_open_departments_count' => 0,
            'created_requests_done_departments_count' => 0,
        ],
        'distributing_shift' => [
            'new_assigned_areas_count' => 0,
        ],
    ];
}

/* ============================================================================
 * GUEST REQUESTS
 * ==========================================================================*/

function gr_count_open_pending(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    string $extra_sql = '',
    array $extra_params = []
): int {
    $sql = "
        SELECT COUNT(*)
        FROM guest_requests gr
        WHERE gr.hotel_id = ?
          $scope_sql
          $extra_sql
          AND gr.status NOT IN ('DONE', 'CANCELED')
          AND (
                IFNULL(gr.sla_minutes, 0) <= 0
                OR DATE_ADD(gr.created_at, INTERVAL IFNULL(gr.sla_minutes, 0) MINUTE) >= NOW()
              )
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params, $extra_params));
}

function gr_count_open_late(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    string $extra_sql = '',
    array $extra_params = []
): int {
    $sql = "
        SELECT COUNT(*)
        FROM guest_requests gr
        WHERE gr.hotel_id = ?
          $scope_sql
          $extra_sql
          AND gr.status NOT IN ('DONE', 'CANCELED')
          AND IFNULL(gr.sla_minutes, 0) > 0
          AND DATE_ADD(gr.created_at, INTERVAL IFNULL(gr.sla_minutes, 0) MINUTE) < NOW()
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params, $extra_params));
}

function gr_count_done_today_total(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    string $extra_sql = '',
    array $extra_params = []
): int {
    $sql = "
        SELECT COUNT(*)
        FROM guest_requests gr
        WHERE gr.hotel_id = ?
          $scope_sql
          $extra_sql
          AND gr.status = 'DONE'
          AND DATE(gr.finished_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params, $extra_params));
}

function gr_count_done_today_in_time(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    string $extra_sql = '',
    array $extra_params = []
): int {
    $sql = "
        SELECT COUNT(*)
        FROM guest_requests gr
        WHERE gr.hotel_id = ?
          $scope_sql
          $extra_sql
          AND gr.status = 'DONE'
          AND gr.final_status = 'IN_TIME'
          AND DATE(gr.finished_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params, $extra_params));
}

function gr_count_done_today_late(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    string $extra_sql = '',
    array $extra_params = []
): int {
    $sql = "
        SELECT COUNT(*)
        FROM guest_requests gr
        WHERE gr.hotel_id = ?
          $scope_sql
          $extra_sql
          AND gr.status = 'DONE'
          AND gr.final_status = 'LATE'
          AND DATE(gr.finished_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params, $extra_params));
}

function gr_build_counts_payload(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    string $open_extra_sql = '',
    array $open_extra_params = [],
    string $done_extra_sql = '',
    array $done_extra_params = []
): array {
    return [
        'pending' => gr_count_open_pending(
            $pdo, $hotel_id, $scope_sql, $scope_params, $open_extra_sql, $open_extra_params
        ),
        'late' => gr_count_open_late(
            $pdo, $hotel_id, $scope_sql, $scope_params, $open_extra_sql, $open_extra_params
        ),
        'done_total_today' => gr_count_done_today_total(
            $pdo, $hotel_id, $scope_sql, $scope_params, $done_extra_sql, $done_extra_params
        ),
        'done_in_time_today' => gr_count_done_today_in_time(
            $pdo, $hotel_id, $scope_sql, $scope_params, $done_extra_sql, $done_extra_params
        ),
        'done_late_today' => gr_count_done_today_late(
            $pdo, $hotel_id, $scope_sql, $scope_params, $done_extra_sql, $done_extra_params
        ),
    ];
}

/* ============================================================================
 * HANDOVER
 * ==========================================================================*/

function ho_count_department_open(PDO $pdo, int $hotel_id, string $scope_sql, array $scope_params): int
{
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.status = 'OPEN'
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params));
}

function ho_count_department_late(PDO $pdo, int $hotel_id, string $scope_sql, array $scope_params): int
{
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.status = 'OPEN'
          AND ht.notify_at < NOW()
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params));
}

function ho_count_department_done_today(PDO $pdo, int $hotel_id, string $scope_sql, array $scope_params): int
{
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.status = 'DONE'
          AND DATE(ht.done_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params));
}

function ho_count_created_by_me_open(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    int $user_id
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.created_by = ?
          AND ht.status = 'OPEN'
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params, [$user_id]));
}

function ho_count_done_by_me_today(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    int $user_id
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.done_by = ?
          AND ht.status = 'DONE'
          AND DATE(ht.done_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params, [$user_id]));
}

function ho_count_my_assignments_open(
    PDO $pdo,
    int $hotel_id,
    string $scope_sql,
    array $scope_params,
    int $user_id
): int {
    $sql = "
        SELECT COUNT(*)
        FROM handover_tasks ht
        WHERE ht.hotel_id = ?
          $scope_sql
          AND ht.status = 'OPEN'
          AND EXISTS (
                SELECT 1
                FROM assignments ta
                WHERE ta.hotel_id = ?
                  AND ta.entity_type = 'HANDOVER'
                  AND ta.entity_id = ht.task_id
                  AND ta.assigned_to = ?
                  AND ta.completed_at IS NULL
          )
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $scope_params, [$hotel_id, $user_id]));
}

/* ============================================================================
 * MANAGER INSTRUCTIONS
 * ==========================================================================*/

function mi_count_new_active_instructions(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM instructions_managers im
        WHERE im.hotel_id = ?
          AND im.is_archived = 0
          AND DATE(im.created_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

// function mi_count_unread_instructions(PDO $pdo, int $hotel_id, int $user_id): int
// {
//     $sql = "
//         SELECT COUNT(*)
//         FROM instructions_managers im
//         WHERE im.hotel_id = ?
//           AND im.is_archived = 0
//           AND NOT EXISTS (
//                 SELECT 1
//                 FROM acknowledgements ack
//                 WHERE ack.entity_type = 'MANAGER_INSTRUCTION'
//                   AND ack.entity_id = im.instr_m_id
//                   AND ack.user_id = ?
//                   AND ack.ack_type = 'SEEN'
//           )
//     ";

//     return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
// }
function mi_count_unread_instructions(PDO $pdo, int $hotel_id, int $user_id): int
{
    return mi_count_un_acked_instructions($pdo, $hotel_id, $user_id);
}

function mi_count_attachments(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM attachments att
        INNER JOIN instructions_managers im
            ON im.instr_m_id = att.entity_id
           AND im.hotel_id = ?
           AND im.is_archived = 0
        WHERE att.entity_type = 'MANAGER_INSTRUCTION'
          AND IFNULL(att.is_deleted, 0) = 0
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function mi_count_un_acked_instructions(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM instructions_managers im
        WHERE im.hotel_id = ?
          AND im.is_archived = 0
          AND NOT EXISTS (
                SELECT 1
                FROM acknowledgements ack
                WHERE ack.entity_type = 'MANAGER_INSTRUCTION'
                  AND ack.entity_id = im.instr_m_id
                  AND ack.user_id = ?
                  AND ack.ack_type = 'AGREED'
          )
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
}

/* ============================================================================
 * DEPARTMENT INSTRUCTIONS
 * ==========================================================================*/

function di_count_new_active_instructions(PDO $pdo, int $hotel_id, int $target_dep_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM instructions_for_departments
        WHERE hotel_id = ?
          AND target_dep_id = ?
          AND is_archived = 0
          AND DATE(created_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $target_dep_id]);
}

// function di_count_unread_instructions(PDO $pdo, int $hotel_id, int $target_dep_id, int $user_id): int
// {
//     $sql = "
//         SELECT COUNT(*)
//         FROM instructions_for_departments df
//         WHERE df.hotel_id = ?
//           AND df.target_dep_id = ?
//           AND df.is_archived = 0
//           AND NOT EXISTS (
//                 SELECT 1
//                 FROM acknowledgements ack
//                 WHERE ack.entity_type = 'DEPARTMENT_INSTRUCTION'
//                   AND ack.entity_id = df.instr_d_id
//                   AND ack.user_id = ?
//                   AND ack.ack_type = 'SEEN'
//           )
//     ";

//     return fetch_count($pdo, $sql, [$hotel_id, $target_dep_id, $user_id]);
// }
function di_count_unread_instructions(PDO $pdo, int $hotel_id, int $target_dep_id, int $user_id): int
{
    return di_count_un_acked_instructions($pdo, $hotel_id, $target_dep_id, $user_id);
}

function di_count_attachments(PDO $pdo, int $hotel_id, int $target_dep_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM attachments att
        JOIN instructions_for_departments df
          ON df.instr_d_id = att.entity_id
        WHERE att.entity_type = 'DEPARTMENT_INSTRUCTION'
          AND att.is_deleted = 0
          AND df.hotel_id = ?
          AND df.target_dep_id = ?
          AND df.is_archived = 0
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $target_dep_id]);
}

function di_count_un_acked_instructions(PDO $pdo, int $hotel_id, int $target_dep_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM instructions_for_departments df
        WHERE df.hotel_id = ?
          AND df.target_dep_id = ?
          AND df.is_archived = 0
          AND NOT EXISTS (
                SELECT 1
                FROM acknowledgements ack
                WHERE ack.entity_type = 'DEPARTMENT_INSTRUCTION'
                  AND ack.entity_id = df.instr_d_id
                  AND ack.user_id = ?
                  AND ack.ack_type = 'AGREED'
          )
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $target_dep_id, $user_id]);
}

/* ============================================================================
 * COMPLAINTS
 * ==========================================================================*/

function gc_count_complaints_today(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND DATE(gc.created_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function gc_count_open_unreviewed(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND gc.state = 'open'
          AND gc.reviewer IS NULL
          AND gc.reviewed_at IS NULL
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function gc_count_in_progress_all(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND gc.state = 'open'
          AND gc.reviewer IS NOT NULL
          AND gc.reviewed_at IS NOT NULL
          AND gc.finish_by IS NULL
          AND gc.finish_at IS NULL
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

function gc_count_in_progress_by_departments(PDO $pdo, int $hotel_id, array $dep_ids): int
{
    if (empty($dep_ids)) {
        return 0;
    }

    $ph = build_placeholders(count($dep_ids));

    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND gc.state = 'open'
          AND gc.reviewer IS NOT NULL
          AND gc.reviewed_at IS NOT NULL
          AND gc.finish_by IS NULL
          AND gc.finish_at IS NULL
          AND gc.dep_id IN ($ph)
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $dep_ids));
}

function gc_count_closed_today(PDO $pdo, int $hotel_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM guest_complaint gc
        WHERE gc.hotel_id = ?
          AND gc.state = 'finish'
          AND gc.reviewer IS NOT NULL
          AND gc.reviewed_at IS NOT NULL
          AND gc.finish_by IS NOT NULL
          AND gc.finish_at IS NOT NULL
          AND DATE(gc.finish_at) = CURDATE()
    ";

    return fetch_count($pdo, $sql, [$hotel_id]);
}

/* ============================================================================
 * INTERNAL REQUESTS
 * ==========================================================================*/

function ir_count_department_open_rows(PDO $pdo, int $hotel_id, array $dep_ids): int
{
    if (empty($dep_ids)) {
        return 0;
    }

    $ph = build_placeholders(count($dep_ids));

    $sql = "
        SELECT COUNT(*)
        FROM internal_request_departments ird
        INNER JOIN internal_requests ir
            ON ir.ir_id = ird.ir_id
           AND ir.hotel_id = ?
        WHERE ird.dep_id IN ($ph)
          AND ird.status IN ('NEW', 'PENDING')
          AND ir.status <> 'CANCELED'
    ";

    return fetch_count($pdo, $sql, array_merge([$hotel_id], $dep_ids));
}

function ir_count_created_requests_open(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(DISTINCT ir.ir_id)
        FROM internal_requests ir
        INNER JOIN internal_request_departments ird
            ON ird.ir_id = ir.ir_id
        WHERE ir.hotel_id = ?
          AND ir.created_by = ?
          AND ir.status <> 'CANCELED'
          AND ird.status IN ('NEW', 'PENDING')
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
}

function ir_count_created_requests_open_departments(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM internal_request_departments ird
        INNER JOIN internal_requests ir
            ON ir.ir_id = ird.ir_id
        WHERE ir.hotel_id = ?
          AND ir.created_by = ?
          AND ir.status <> 'CANCELED'
          AND ird.status IN ('NEW', 'PENDING')
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
}

function ir_count_created_requests_done_departments(PDO $pdo, int $hotel_id, int $user_id): int
{
    $sql = "
        SELECT COUNT(*)
        FROM internal_request_departments ird
        INNER JOIN internal_requests ir
            ON ir.ir_id = ird.ir_id
        WHERE ir.hotel_id = ?
          AND ir.created_by = ?
          AND ir.status <> 'CANCELED'
          AND ird.status = 'DONE'
    ";

    return fetch_count($pdo, $sql, [$hotel_id, $user_id]);
}

/* ============================================================================
 * DISTRIBUTING SHIFT
 * ==========================================================================*/

function ds_count_new_assigned_areas(PDO $pdo, int $hotel_id, int $user_id, int $dep_id): int
{
    $entityType = 'DISTRIBUTING_SHIFT';

    $sql = "
        SELECT COUNT(DISTINCT ra.area_id)
        FROM assignments a
        INNER JOIN room_areas ra
            ON ra.area_id = a.entity_id
           AND ra.hotel_id = a.hotel_id
        WHERE a.hotel_id = ?
          AND a.entity_type = ?
          AND a.completed_at IS NULL
          AND a.assigned_to = ?
          AND ra.dep_id = ?
          AND ra.is_active = 1
          AND NOT EXISTS (
                SELECT 1
                FROM acknowledgements ack
                WHERE ack.entity_type = ?
                  AND ack.entity_id = ra.area_id
                  AND ack.user_id = ?
          )
    ";

    return fetch_count($pdo, $sql, [
        $hotel_id,
        $entityType,
        $user_id,
        $dep_id,
        $entityType,
        $user_id,
    ]);
}

try {
    $hotel_id = (int)($auth_user['hotel_id'] ?? ($auth_user['hotel']['hotel_id'] ?? 0));
    $user_id  = (int)($auth_user['user_id'] ?? 0);

    if ($hotel_id <= 0 || $user_id <= 0) {
        json_fail('Unauthorized', 401);
    }

    $dep_raw = input_param('dep_id');
    $dep_str = strv($dep_raw);
    if ($dep_str === '' || !ctype_digit($dep_str)) {
        json_fail('dep_id is required', 400);
    }
    $selected_dep_id = (int)$dep_str;

    $role = fetch_user_role($pdo, $user_id);
    if ($role === '') {
        json_fail('Unauthorized', 401);
    }

    $user_dep_ids_all = fetch_user_department_ids($pdo, $hotel_id, $user_id);
    $user_dep_ids_gt1 = fetch_user_department_ids_gt1($pdo, $hotel_id, $user_id);

    if (is_hotel_admin_role($role)) {
        json_ok(zero_home_dashboard_payload());
    }

    /* ----------------------------------------------------------------------
     * guest_requests scope
     * --------------------------------------------------------------------*/
    $gr_scope = build_guest_requests_scope($selected_dep_id, $role, $user_dep_ids_gt1);
    $gr_scope_sql = $gr_scope['sql'];
    $gr_scope_params = $gr_scope['params'];

    $guest_requests = [
        'to_my_department' => gr_build_counts_payload(
            $pdo,
            $hotel_id,
            $gr_scope_sql,
            $gr_scope_params
        ),
        'i_created' => gr_build_counts_payload(
            $pdo,
            $hotel_id,
            $gr_scope_sql,
            $gr_scope_params,
            ' AND gr.created_by = ? ',
            [$user_id],
            ' AND gr.created_by = ? ',
            [$user_id]
        ),
        'my_assignments' => gr_build_counts_payload(
            $pdo,
            $hotel_id,
            $gr_scope_sql,
            $gr_scope_params,
            "
              AND EXISTS (
                    SELECT 1
                    FROM assignments ta
                    WHERE ta.hotel_id = ?
                      AND ta.entity_type = 'GUEST_REQUEST'
                      AND ta.entity_id = gr.req_id
                      AND ta.assigned_to = ?
                      AND ta.completed_at IS NULL
              )
            ",
            [$hotel_id, $user_id],
            ' AND gr.finished_by = ? ',
            [$user_id]
        ),
    ];

    /* ----------------------------------------------------------------------
     * handover scope
     * --------------------------------------------------------------------*/
    $ho_scope = build_handover_scope($selected_dep_id, $role, $user_dep_ids_gt1);
    $ho_scope_sql = $ho_scope['sql'];
    $ho_scope_params = $ho_scope['params'];

    $handover = [
        'to_my_department' => [
            'open' => ho_count_department_open($pdo, $hotel_id, $ho_scope_sql, $ho_scope_params),
            'late' => ho_count_department_late($pdo, $hotel_id, $ho_scope_sql, $ho_scope_params),
            'done_today' => ho_count_department_done_today($pdo, $hotel_id, $ho_scope_sql, $ho_scope_params),
        ],
        'created_by_me' => ho_count_created_by_me_open($pdo, $hotel_id, $ho_scope_sql, $ho_scope_params, $user_id),
        'done_by_me_today' => ho_count_done_by_me_today($pdo, $hotel_id, $ho_scope_sql, $ho_scope_params, $user_id),
        'my_assignments' => ho_count_my_assignments_open($pdo, $hotel_id, $ho_scope_sql, $ho_scope_params, $user_id),
    ];

    /* ----------------------------------------------------------------------
     * manager instructions
     * --------------------------------------------------------------------*/
    if (is_manager_instruction_allowed_role($role)) {
        $manager_instructions = [
            'new_active_instructions' => mi_count_new_active_instructions($pdo, $hotel_id),
            'unread_instructions' => mi_count_unread_instructions($pdo, $hotel_id, $user_id),
            'attachments_count' => mi_count_attachments($pdo, $hotel_id),
            'un_acked_instructions' => mi_count_un_acked_instructions($pdo, $hotel_id, $user_id),
        ];
    } else {
        $manager_instructions = [
            'new_active_instructions' => 0,
            'unread_instructions' => 0,
            'attachments_count' => 0,
            'un_acked_instructions' => 0,
        ];
    }

    /* ----------------------------------------------------------------------
     * department instructions
     * dep_id here is used as target_dep_id
     * --------------------------------------------------------------------*/
    $department_instructions = [
        'new_active_instructions' => di_count_new_active_instructions($pdo, $hotel_id, $selected_dep_id),
        'unread_instructions' => di_count_unread_instructions($pdo, $hotel_id, $selected_dep_id, $user_id),
        'attachments_count' => di_count_attachments($pdo, $hotel_id, $selected_dep_id),
        'un_acked_instructions' => di_count_un_acked_instructions($pdo, $hotel_id, $selected_dep_id, $user_id),
    ];

    /* ----------------------------------------------------------------------
     * complaints
     * --------------------------------------------------------------------*/
    $can_view_all_complaints = false;
    if (is_gm_role($role) || is_manager_role($role) || user_belongs_to_department($user_dep_ids_all, 14)) {
        $can_view_all_complaints = true;
    }

    $complaints = [
        'complaints_today' => gc_count_complaints_today($pdo, $hotel_id),
        'open_unreviewed_complaints' => gc_count_open_unreviewed($pdo, $hotel_id),
        'in_progress_complaints' => $can_view_all_complaints
            ? gc_count_in_progress_all($pdo, $hotel_id)
            : gc_count_in_progress_by_departments($pdo, $hotel_id, $user_dep_ids_all),
        'closed_today_complaints' => gc_count_closed_today($pdo, $hotel_id),
    ];

    /* ----------------------------------------------------------------------
     * internal requests
     * --------------------------------------------------------------------*/
    $internal_requests = [
        'department_open_requests_count' => ir_count_department_open_rows($pdo, $hotel_id, $user_dep_ids_gt1),
        'created_requests_open_count' => ir_count_created_requests_open($pdo, $hotel_id, $user_id),
        'created_requests_open_departments_count' => ir_count_created_requests_open_departments($pdo, $hotel_id, $user_id),
        'created_requests_done_departments_count' => ir_count_created_requests_done_departments($pdo, $hotel_id, $user_id),
    ];

    /* ----------------------------------------------------------------------
     * distributing shift
     * --------------------------------------------------------------------*/
    $distributing_shift = [
        'new_assigned_areas_count' => ds_count_new_assigned_areas($pdo, $hotel_id, $user_id, $selected_dep_id),
    ];

    json_ok([
        'guest_requests' => $guest_requests,
        'handover' => $handover,
        'manager_instructions' => $manager_instructions,
        'department_instructions' => $department_instructions,
        'complaints' => $complaints,
        'internal_requests' => $internal_requests,
        'distributing_shift' => $distributing_shift,
    ]);

} catch (Throwable $e) {
    json_fail('Server error', 500);
}