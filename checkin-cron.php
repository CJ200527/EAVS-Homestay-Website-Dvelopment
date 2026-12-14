<?php
// Token-guarded scheduled endpoint (v0.24.20).
// Point Alwaysdata's scheduled task (or any external cron/app) at:
//   /checkin-cron.php?token=<cron_token>     (or header: X-EAV-Token)
// It releases expired holds, sends the arrival-day reminder and the T-10 min /
// check-in-time notifications, then returns a clean JSON payload (including
// today's check-in notification feed) that a companion app can also consume.
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/money.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function checkin_cron_out($code, array $payload) {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$expected = trim((string)setting('cron_token', ''));
if ($expected === '') {
    checkin_cron_out(503, ['ok' => false, 'error' => 'Scheduled task token is not configured. Generate one in Admin Settings > System health.']);
}
$given = (string)($_GET['token'] ?? ($_SERVER['HTTP_X_EAV_TOKEN'] ?? ''));
if ($given === '' || !hash_equals($expected, $given)) {
    checkin_cron_out(403, ['ok' => false, 'error' => 'Invalid token.']);
}

$dry = !empty($_GET['dry']) && (string)$_GET['dry'] !== '0';
try {
    $res = checkin_cron_run($conn, $dry);
    if (!$dry) setting_save($conn, ['checkin_cron_last_run' => date('c')]);
} catch (Throwable $e) {
    error_log('EAVS checkin-cron failed: ' . $e->getMessage());
    checkin_cron_out(500, ['ok' => false, 'error' => 'Scheduled task failed.']);
}

checkin_cron_out(200, [
    'ok' => true,
    'version' => APP_VERSION,
    'ran_at' => date('c'),
    'dry_run' => $dry,
    'expired' => (int)$res['expired'],
    'reminders' => (int)$res['reminders'],
    'notifications' => [
        'pre' => (int)$res['notifications']['pre'],
        'due' => (int)$res['notifications']['due'],
        'admin' => (int)$res['notifications']['admin'],
        'ready' => (bool)$res['notifications']['ready'],
    ],
    'feed' => $res['feed'],
]);
