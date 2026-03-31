<?php
declare(strict_types=1);

/**
 * Lista el schedule completo.
 */

header('Content-Type: application/json; charset=utf-8');
/*
require __DIR__ . '/../lib/auth.php';
require_api_token();
*/
$cfg = require __DIR__ . '/../config/db.php';

try {
    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $rows = $pdo->query("SELECT * FROM schedule ORDER BY day_of_week ASC, start_time ASC")->fetchAll();

    echo json_encode(['ok' => true, 'rows' => $rows], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES);
}
