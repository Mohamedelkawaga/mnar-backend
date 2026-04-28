<?php
/**
 * core/main_gate.php
 *
 * Goal:
 * - Block any API call if the user's hotel subscription is expired OR hotel is inactive.
 * - Minimal changes: just add ONE line in old PHP files:
 *      require_once __DIR__ . '/../core/main_gate.php';
 *
 * Notes:
 * - Works with your current core/connect.php (PDO $pdo) + core/response.php.
 * - If hotel_id is not sent, we try to resolve it from user_id (recommended).
 * - Platform hotel_id = 1 is always allowed (MNAR PLATFORM).
 */

require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/response.php';

/** Backward compatible helper (some scripts used response()) */
if (!function_exists('response')) {
    function response($success, $message, $data = null, $http_code = 200) {
        if (function_exists('send_json')) {
            send_json($success, $message, $data, $http_code);
        }
        echo json_encode(["success" => (bool)$success, "message" => $message, "data" => $data], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/** Read JSON body safely once */
function _gate_read_json_body() {
    static $cached = null;
    if ($cached !== null) return $cached;
    $raw = file_get_contents('php://input');
    $arr = json_decode($raw, true);
    $cached = is_array($arr) ? $arr : [];
    return $cached;
}

/** Get param from GET/POST/JSON */
function _gate_param($key) {
    if (isset($_GET[$key])) return $_GET[$key];
    if (isset($_POST[$key])) return $_POST[$key];
    $json = _gate_read_json_body();
    if (isset($json[$key])) return $json[$key];
    return null;
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    response(false, "Database connection not found. Make sure core/connect.php exposes $pdo (PDO).");
}

$hotel_id = _gate_param('hotel_id');
$user_id  = _gate_param('user_id');

/**
 * If hotel_id was NOT sent, resolve it from user_id
 * This is the preferred flow in your app (user_id is always known from SharedPrefs).
 */
if (!$hotel_id && $user_id) {
    $stmt = $pdo->prepare("SELECT hotel_id FROM users WHERE user_id = ? LIMIT 1");
    $stmt->execute([(int)$user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row && isset($row['hotel_id'])) {
        $hotel_id = (int)$row['hotel_id'];
    }
}

$hotel_id = (int)$hotel_id;

/** If still missing, block */
if (!$hotel_id) {
    response(false, "Hotel ID is required.", [
        "error_code" => "HOTEL_ID_REQUIRED",
        "clear_session" => true,
        "redirect" => "LOGIN"
    ], 400);
}

/** MNAR PLATFORM (hotel_id = 1) is always allowed */
if ($hotel_id === 1) {
    $GLOBALS['gate_hotel_id'] = 1;
    return;
}

/** Read hotel row. */
$stmt = $pdo->prepare("
    SELECT
        hotel_id,
        is_active,
        expires_at
    FROM hotels
    WHERE hotel_id = ?
    LIMIT 1
");
$stmt->execute([$hotel_id]);
$hotel = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$hotel) {
    response(false, "Hotel not found. Please contact support.", [
        "error_code" => "HOTEL_NOT_FOUND",
        "hotel_id" => $hotel_id,
        "clear_session" => true,
        "redirect" => "SUPPORT"
    ], 403);
}

$is_active = isset($hotel['is_active']) ? (int)$hotel['is_active'] : 0;
$expires_at = $hotel['expires_at'] ?? null;

/** inactive hotel */
if ($is_active !== 1) {
    response(false, "Hotel is inactive. Please contact support.", [
        "error_code" => "HOTEL_INACTIVE",
        "hotel_id" => $hotel_id,
        "clear_session" => true,
        "redirect" => "SUPPORT"
    ], 403);
}

/** expired hotel: only if expires_at is not NULL and is in the past */
if (!empty($expires_at)) {
    $exp_ts = strtotime($expires_at);
    if ($exp_ts !== false && $exp_ts < time()) {
        response(false, "Hotel subscription expired. Please contact support.", [
            "error_code" => "HOTEL_EXPIRED",
            "hotel_id" => $hotel_id,
            "expires_at" => $expires_at,
            "clear_session" => true,
            "redirect" => "SUPPORT"
        ], 403);
    }
}

/** Passed */
$GLOBALS['gate_hotel_id'] = $hotel_id;
return;
