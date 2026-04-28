<?php

declare(strict_types=1);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$DB_HOST = 'localhost';
$DB_NAME = 'mnar_hotel';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'DB connection failed']);
    exit;
}

// declare(strict_types=1);

// header('Access-Control-Allow-Origin: *');
// header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
// header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

// if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
//     http_response_code(200);
//     exit;
// }

// $DB_HOST = 'sql202.infinityfree.com';
// $DB_NAME = 'if0_41777300_mnar_hotel';
// $DB_USER = 'if0_41777300';
// $DB_PASS = 'MNRAR8800272h';

// try {
//     $pdo = new PDO(
//         "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
//         $DB_USER,
//         $DB_PASS,
//         [
//             PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
//             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
//         ]
//     );
// } catch (Throwable $e) {
//     http_response_code(500);
//     echo json_encode([
//         'success' => false,
//         'message' => 'DB connection failed',
//         'error' => $e->getMessage() 
//     ]);
//     exit;
// }