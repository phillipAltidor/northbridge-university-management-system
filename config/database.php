<?php
require_once __DIR__ . '/../includes/environment.php';
try {
    $connection = runtime_database_configuration();
    $host = $connection['DB_HOST'];
    $port = $connection['DB_PORT'];
    $database = $connection['DB_NAME'];
    $username = $connection['DB_USER'];
    $password = $connection['DB_PASS'];
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4", $username, $password, $connection['options']);
    if (runtime_is_production()) {
        $transport = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);
        if (!$transport || ($transport[1] ?? '') === '') throw new RuntimeException('Encrypted database transport is required.');
    }
} catch (Throwable $error) {
    error_log('Northbridge database configuration/connection refused.');
    http_response_code(503);
    exit('Database access is temporarily unavailable. Contact the system administrator.');
}
