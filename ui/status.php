<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$obsCfg = require __DIR__ . '/config/obs.php';
require __DIR__ . '/lib/obsws.php';

$response = [
    'ok'           => true,
    'obsReachable' => false,
    'streaming'    => false,
    'transition'   => false,
    'lastAction'   => 'None',
    'message'      => '',
    'checkedAt'    => date('c'),
    'error'        => null,
];

try {
    $obs = new ObsWs(
        (string)$obsCfg['host'],
        (int)$obsCfg['port'],
        (string)$obsCfg['password'],
        (int)($obsCfg['rpcVersion'] ?? 1)
    );

    // Si llega aquí, OBS responde
    $response['obsReachable'] = true;

    // Estado de streaming real
    $response['streaming'] = $obs->isStreaming();

    // Detección simple de transición (flag temporal)
    $transitionFile = sys_get_temp_dir() . '/obs-transition.json';
    if (file_exists($transitionFile)) {
        $data = json_decode(file_get_contents($transitionFile), true);
        if ($data && time() - $data['ts'] < 15) {
            $response['transition'] = true;
            $response['lastAction'] = $data['action'];
        }
    }

    // Mensaje humano
    if ($response['transition']) {
        $response['message'] = 'Ejecutando acción…';
    } elseif ($response['streaming']) {
        $response['message'] = 'Emitiendo';
    } else {
        $response['message'] = 'Listo para emitir';
    }

} catch (Throwable $e) {
    $response['ok'] = false;
    $response['error'] = $e->getMessage();
    $response['message'] = 'OBS no disponible';
}

echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
