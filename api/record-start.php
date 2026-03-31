<?php
declare(strict_types=1);

/**
 * Inicia la grabación en OBS (StartRecord).
 * El password ya NO vive aquí: se lee desde /config/obs.php
 */

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', '/var/log/php-errors.log');

header('Content-Type: application/json; charset=utf-8');

try {
    require __DIR__ . '/../lib/obsws.php';

    // Cargar config de OBS
    $obsCfg = require __DIR__ . '/../config/obs.php';

    $obs = new ObsWs(
        $obsCfg['host'],
        (int)$obsCfg['port'],
        (string)$obsCfg['password']
    );

    $obs->startRecord();

    echo json_encode([
        'ok' => true,
        'action' => 'StartRecord',
        'time' => date('c'),
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'action' => 'StartRecord',
        'error' => $e->getMessage(),
        'time' => date('c'),
    ], JSON_UNESCAPED_SLASHES);
}
