<?php
declare(strict_types=1);

/**
 * Detiene la grabación en OBS (StopRecord).
 * El password se lee desde /config/obs.php
 */

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', '/var/log/php-errors.log');

header('Content-Type: application/json; charset=utf-8');

try {
    require __DIR__ . '/../lib/obsws.php';

    $obsCfg = require __DIR__ . '/../config/obs.php';

    $obs = new ObsWs(
        $obsCfg['host'],
        (int)$obsCfg['port'],
        (string)$obsCfg['password']
    );

    $obs->stopRecord();

    echo json_encode([
        'ok' => true,
        'action' => 'StopRecord',
        'time' => date('c'),
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'action' => 'StopRecord',
        'error' => $e->getMessage(),
        'time' => date('c'),
    ], JSON_UNESCAPED_SLASHES);
}
