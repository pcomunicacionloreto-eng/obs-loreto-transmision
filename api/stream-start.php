<?php
declare(strict_types=1);

/**
 * stream-start.php
 *
 * Inicia la transmisión en OBS vía WebSocket.
 *
 * - exit(0) si ok=true
 * - exit(1) si ok=false
 * - Retry de conexión para evitar fallos intermitentes al arrancar OBS
 *
 * Salida: JSON (tanto en HTTP como en CLI). El runner captura el output.
 */

header('Content-Type: application/json; charset=utf-8');

$payload = [
    'ok' => false,
    'action' => 'StartStream',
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

    $host = (string)($obsCfg['host'] ?? '127.0.0.1');
    $port = (int)($obsCfg['port'] ?? 4455);
    $rpcV = (int)($obsCfg['rpcVersion'] ?? 1);

    $obs = null;
    $lastErr = null;
    $connectedAtTry = null;

    $t0 = microtime(true);

    // Reintentos de conexión / handshake
    for ($i = 1; $i <= $MAX_RETRIES; $i++) {
        try {
            $obs = new ObsWs(
                $host,
                $port,
                (string)($obsCfg['password'] ?? ''),
                $rpcV
            );

            // "Toque" mínimo para confirmar que WS responde.
            // Si no responde, lanzará excepción y reintentamos.
            $obs->isStreaming();

            $connectedAtTry = $i;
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

    if ($lastErr || !$obs) {
        $elapsed = (int)round((microtime(true) - $t0) * 1000);
        throw new RuntimeException(
            "No se pudo conectar a OBS WS en {$host}:{$port} tras {$MAX_RETRIES} intentos ({$elapsed}ms). Último error: " . ($lastErr ? $lastErr->getMessage() : 'desconocido'),
            0,
            $lastErr instanceof Throwable ? $lastErr : null
        );
    }

    // Evitar error si ya está emitiendo
    if ($obs->isStreaming()) {
        $payload['ok'] = true;
        $payload['note'] = 'Ya estaba emitiendo';
        $payload['ws'] = [
            'host' => $host,
            'port' => $port,
            'connected_try' => $connectedAtTry,
        ];

        echo json_encode($payload, JSON_UNESCAPED_SLASHES);
        exit(0);
    }

    // Iniciar transmisión
    $obs->startStream();

    $payload['ok'] = true;
    $payload['ws'] = [
        'host' => $host,
        'port' => $port,
        'connected_try' => $connectedAtTry,
    ];

    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit(0);

} catch (Throwable $e) {
    http_response_code(500);

    $payload['ok'] = false;
    $payload['error'] = $e->getMessage();

    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit(1);
}

