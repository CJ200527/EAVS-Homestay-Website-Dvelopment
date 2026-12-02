<?php
// Database connection for XAMPP (default: localhost, root, no password)
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'eavs_homestay';

$local = PHP_SAPI === 'cli' || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);

try {
    $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    if ($conn->connect_error) {
        throw new mysqli_sql_exception($conn->connect_error);
    }
    $conn->set_charset('utf8mb4');
} catch (Throwable $e) {
    // Never print host/user details to a visitor; log the real reason instead.
    error_log('EAVS DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    if ($local) {
        die('Database connection failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '<br>Please import <b>database.sql</b> in phpMyAdmin or run <b>install.php</b>.');
    }
    die('The site cannot reach its database right now. Please try again shortly.');
}
