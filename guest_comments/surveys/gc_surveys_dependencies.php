<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/main_gate.php';

session_start();

try {
    // 1) hotel_id from session (preferred) OR fallback for testing
    $hotel_id = 0;
    if (isset($_SESSION['hotel_id'])) {
        $hotel_id = (int)$_SESSION['hotel_id'];
    } elseif (isset($_GET['hotel_id'])) {
        $hotel_id = (int)$_GET['hotel_id']; // fallback for Postman testing
    }

    if ($hotel_id <= 0) {
        send_json(false, 'hotel_id is required (session or ?hotel_id=)', null, 400);
    }

    // 2) language from session or query (ar/en)
    $lang = 'ar';
    if (isset($_SESSION['lang'])) {
        $lang = ($_SESSION['lang'] === 'en') ? 'en' : 'ar';
    } elseif (isset($_GET['lang'])) {
        $lang = ($_GET['lang'] === 'en') ? 'en' : 'ar';
    }

    // 3) ROOMS + ROOM TYPE (active only)
    $stmtRooms = $pdo->prepare("
        SELECT
            r.room_id,
            r.room_no,
            r.type_id,
            rt.type_name
        FROM rooms r
        LEFT JOIN room_types rt ON rt.type_id = r.type_id
        WHERE r.hotel_id = :hid
          AND (r.is_active = 1 OR r.is_active IS NULL)
        ORDER BY CAST(r.room_no AS UNSIGNED), r.room_no
    ");
    $stmtRooms->execute([':hid' => $hotel_id]);
    $rooms = $stmtRooms->fetchAll();

    // 4) QUESTIONS (active only) + return ONE text field based on language
    // NOTE: to avoid SQL injection concerns, we only allow ar/en and then build the CASE safely.
    $stmtQ = $pdo->query("
        SELECT
            GCQ_ID,
            CASE
                WHEN '{$lang}' = 'en' THEN GCQ_TEXT_EN
                ELSE GCQ_TEXT_AR
            END AS question_text,
            GCQ_SORT_ORDER
        FROM GC_QUESTIONS
        WHERE GCQ_IS_ACTIVE = 1
        ORDER BY GCQ_SORT_ORDER ASC, GCQ_ID ASC
    ");
    $questions = $stmtQ->fetchAll();

    // 5) Dropdown lists (ONE label based on language)
    $booking_sources = [
        ['value' => 'BOOKING',   'label' => ($lang === 'en' ? 'Booking'    : 'بوكينج')],
        ['value' => 'EXPEDIA',   'label' => ($lang === 'en' ? 'Expedia'    : 'اكسبيديا')],
        ['value' => 'CORPORATE', 'label' => ($lang === 'en' ? 'Corporate'  : 'كوربريت')],
        ['value' => 'WALK_IN',   'label' => ($lang === 'en' ? 'Walk-in'    : 'والك إن')],
    ];

    $event_types = [
        ['value' => 'DURING_STAY', 'label' => ($lang === 'en' ? 'During stay' : 'أثناء الإقامة')],
        ['value' => 'CHECKOUT',    'label' => ($lang === 'en' ? 'Checkout'    : 'تسجيل الخروج')],
        ['value' => 'COMPLAINT',   'label' => ($lang === 'en' ? 'Complaint'   : 'شكوى نزيل')],
        ['value' => 'FREE_SURVEY', 'label' => ($lang === 'en' ? 'Free survey' : 'استبيان حر')],
    ];

    send_json(true, 'OK', [
        'hotel_id' => $hotel_id,
        'lang' => $lang,
        'rooms' => $rooms,
        'questions' => $questions,
        'booking_sources' => $booking_sources,
        'event_types' => $event_types
    ]);

} catch (Throwable $e) {
    send_json(false, 'Server error', ['error' => $e->getMessage()], 500);
}
