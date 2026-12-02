<?php require_once __DIR__ . '/../config/session.php';
if(!isset($_SESSION['admin'])){header('Location: login.php');exit;}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (!function_exists('is_owner')) {
    function is_owner(){ return ($_SESSION['admin_role'] ?? 'staff') === 'owner'; }
}
if (!function_exists('require_owner')) {
    function require_owner(){ if(!is_owner()){http_response_code(403); die('Owners only.');} }
}
