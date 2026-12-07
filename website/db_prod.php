<?php
$dbname   = getenv('DB_NAME') ?: 'compute_market';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') ?: '';
$socket   = getenv('CLOUD_SQL_CONNECTION_NAME');

try {
    $pdo = new PDO(
        "mysql:unix_socket=/cloudsql/$socket;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Database connection failed: " . $e->getMessage());
}
?>