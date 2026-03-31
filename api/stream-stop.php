<?php
declare(strict_types=1);

/**
 * stream-stop.php
 *
 * Detiene la transmisión en OBS vía WebSocket.
 *
 * Importante:
 * - CLI / cron: el exit code es la verdad.
 *   - exit(0) si ok=true
 *   - exit(1) si ok=false
 * - HTTP: devuelve JSON y, en caso de error, HTTP 500.
 *
 * Robustez:
 * - Retry de conexión por si OBS/WebSocket está arrancando o reiniciando.
 */

header('Content-Type: application/json; charset=utf-8');

$payload = [
    'ok' => false,
    'action' => 'StopStream',
    'time' => date('c'),
];

// Ajustes de retry
$MAX_RETRIES = 10;   // intentos
$SLEEP_MS    = 300;  // espera entre intentos (ms)

try {
    /*
    require __DIR__ . '/../lib/auth.php';
    require_api_token();
    */

    $obsCfg = require __DIR__ . '/../config/obs.php';
    require __DIR__ . '/../lib/obsws.php';

    $lastErr = null;

    // Intentar crear cliente y validar WS con reintentos
    for ($i = 1; $i <= $MAX_RETRIES; $i++) {
        try {
            $obs = new ObsWs(
                (string)$obsCfg['host'],
                (int)$obsCfg['port'],
                (string)$obsCfg['password'],
                (int)($obsCfg['rpcVersion'] ?? 1)
            );

            // Llamada ligera para validar que el WS responde
            $obs->isStreaming();

            $lastErr = null;
            break;

        } catch (Throwable $e) {
            $lastErr = $e;

            if ($i < $MAX_RETRIES) {
                usleep($SLEEP_MS * 1000);
                continue;
            }
        }
    }

    if ($lastErr) {
        throw $lastErr; // agotamos retries
    }

    // Evitar error si ya está parado
    if (!$obs->isStreaming()) {
        $payload['ok'] = true;
        $payload['note'] = 'No estaba emitiendo';

        echo json_encode($payload, JSON_UNESCAPED_SLASHES);
        exit(0);
    }

    // Detener transmisión
    $obs->stopStream();

    $payload['ok'] = true;

    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit(0);

} catch (Throwable $e) {
    http_response_code(500);

    $payload['ok'] = false;
    $payload['error'] = $e->getMessage();

    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit(1);
}
