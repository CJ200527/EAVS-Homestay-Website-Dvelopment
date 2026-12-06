<?php require_once __DIR__ . '/../config/session.php';
if(!isset($_SESSION['admin'])){header('Location: login.php');exit;}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
// Live account check: deactivating, rejecting or deleting an account ends its
// session on the next request; a role change takes effect immediately too.
$aid = (int)($_SESSION['admin_id'] ?? 0);
$ast = $conn->prepare('SELECT role, active, pending FROM admins WHERE id=?');
$ast->bind_param('i', $aid); $ast->execute();
$account = $ast->get_result()->fetch_assoc(); $ast->close();
if (!$account || (int)$account['active'] !== 1 || (int)$account['pending'] !== 0) {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    header('Location: login.php?revoked=1'); exit;
}
$_SESSION['admin_role'] = $account['role'];
// Idle sign-out. Default 10 minutes (v0.23.7); Settings > Alerts & access can change it (0 = never).
$idleMin = setting_int('session_idle_minutes', 10);
if ($idleMin > 0) {
    $last = (int)($_SESSION['last_activity'] ?? 0);
    if ($last > 0 && time() - $last > $idleMin * 60) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
        header('Location: login.php?expired=1'); exit;
    }
    $_SESSION['last_activity'] = time();
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (!function_exists('is_owner')) {
    function is_owner(){ return ($_SESSION['admin_role'] ?? 'staff') === 'owner'; }
}
// Owner and Admin both manage accounts; owner-only business settings stay owner-only.
if (!function_exists('is_admin')) {
    function is_admin(){ return in_array($_SESSION['admin_role'] ?? 'staff', ['owner', 'admin'], true); }
}
if (!function_exists('require_owner')) {
    function require_owner(){ if(!is_owner()){http_response_code(403); die('Owners only.');} }
}
if (!function_exists('require_admin')) {
    function require_admin(){ if(!is_admin()){http_response_code(403); die('Admins only.');} }
}
