<?php
declare(strict_types=1);

// Production error settings
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', '/var/log/php-errors.log');

header('Content-Type: application/json; charset=utf-8');

$cfg = require __DIR__ . '/../config/db.php';

try {
    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $dbOk = (bool)$pdo->query("SELECT 1")->fetchColumn();

    echo json_encode([
        'ok' => true,
        'apache' => true,
        'php' => PHP_VERSION,
        'db' => $dbOk,
        'time' => date('c'),
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
    ]);
}
