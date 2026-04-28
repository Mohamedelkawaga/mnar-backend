<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../core/connect.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/report_access_guard.php';

function h($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function cssTheme(string $theme): string {
    if ($theme === 'print') {
        return "
        body{font-family:Arial;background:#fff;color:#000;margin:0;padding:20px}
        .card{border:1px solid #ddd;border-radius:10px;padding:14px;margin-bottom:12px}
        .title{font-size:18px;font-weight:bold;margin-bottom:6px}
        .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
        .kpi{border:1px solid #ddd;border-radius:8px;padding:10px;text-align:center}
        .kpi .v{font-size:22px;font-weight:bold}
        ";
    }

    return "
    body{font-family:Arial;background:#0b1220;color:#eef;margin:0;padding:20px}
    .card{background:#111c36;border-radius:12px;padding:14px;margin-bottom:12px}
    .title{font-size:18px;font-weight:bold;margin-bottom:6px}
    .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
    .kpi{background:#1b2a4a;border-radius:8px;padding:10px;text-align:center}
    .kpi .v{font-size:22px;font-weight:bold}
    ";
}

try {

    $access = report_access_require($pdo);
    $payload = $access['payload'] ?? [];

    $hotel_id = (int)$access['hotel_id'];
    $from = $payload['from'] ?? '';
    $to = $payload['to'] ?? '';

    $theme = $payload['theme'] === 'print' ? 'print' : 'dark';
    $lang = $payload['lang'] === 'en' ? 'en' : 'ar';

    // 🔥 DATA QUERY
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status='PENDING' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status='LATE' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN status='DONE' THEN 1 ELSE 0 END) AS done,
            SUM(CASE WHEN status='CANCELED' THEN 1 ELSE 0 END) AS canceled
        FROM guest_requests
        WHERE hotel_id = ?
          AND created_at BETWEEN ? AND ?
    ");

    $stmt->execute([$hotel_id, "$from 00:00:00", "$to 23:59:59"]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $title = $lang === 'en'
        ? 'Handover Department Quick Stats'
        : 'إحصائيات التسليم';

?>
<!DOCTYPE html>
<html lang="<?= h($lang) ?>">
<head>
<meta charset="UTF-8">
<title><?= h($title) ?></title>
<style><?= cssTheme($theme) ?></style>
</head>
<body>

<div class="card">
    <div class="title"><?= h($title) ?></div>
    <div><?= h($from) ?> → <?= h($to) ?></div>
</div>

<div class="grid">

    <div class="kpi">
        <div><?= $lang=='en'?'Total':'الإجمالي' ?></div>
        <div class="v"><?= (int)$data['total'] ?></div>
    </div>

    <div class="kpi">
        <div><?= $lang=='en'?'Pending':'معلق' ?></div>
        <div class="v"><?= (int)$data['pending'] ?></div>
    </div>

    <div class="kpi">
        <div><?= $lang=='en'?'Late':'متأخر' ?></div>
        <div class="v"><?= (int)$data['late'] ?></div>
    </div>

    <div class="kpi">
        <div><?= $lang=='en'?'Done':'منتهي' ?></div>
        <div class="v"><?= (int)$data['done'] ?></div>
    </div>

    <div class="kpi">
        <div><?= $lang=='en'?'Canceled':'ملغي' ?></div>
        <div class="v"><?= (int)$data['canceled'] ?></div>
    </div>

</div>

</body>
</html>

<?php
} catch (Throwable $e) {
    json_fail($e->getMessage(), 200);
}