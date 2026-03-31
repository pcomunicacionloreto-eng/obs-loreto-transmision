<?php
declare(strict_types=1);

/**
 * Scheduler streaming (Facebook Live):
 * - Consulta schedule del día
 * - Decide si debería estar emitiendo (within window)
 * - Comprueba si OBS está emitiendo (GetStreamStatus via WS)
 * - Si debe emitir y no emite -> StartStream
 * - Si NO debe emitir y emite -> StopStream
 * - Loguea acciones en action_log
 *
 * Importante: NO inicia ni mata el proceso OBS.
 * OBS debe estar abierto (ideal: autoarranque en sesión).
 */

$cfg = require __DIR__ . '/../config/db.php';
$obsCfg = require __DIR__ . '/../config/obs.php';
require __DIR__ . '/../lib/obsws.php';

$dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

function logAction(PDO $pdo, string $action, string $result, string $message=''): void {
    $stmt = $pdo->prepare("INSERT INTO action_log (event_time, action, result, message) VALUES (NOW(),?,?,?)");
    $stmt->execute([$action, $result, $message]);
}

// 1=Lunes ... 7=Domingo
$day = (int)date('N');
$now = date('H:i:s');

// Obtener ventana de HOY
$stmt = $pdo->prepare("
  SELECT start_time, stop_time
  FROM schedule
  WHERE enabled=1 AND day_of_week = :day
  LIMIT 1
");
$stmt->execute(['day' => $day]);
$row = $stmt->fetch();

$shouldStream = false;
$start = null;
$stop  = null;

if ($row) {
    $start = (string)$row['start_time'];
    $stop  = (string)$row['stop_time'];
    $shouldStream = ($now >= $start && $now <= $stop);
}

try {
    // Conectar a OBS WS y leer estado actual
    $obs = new ObsWs(
        (string)$obsCfg['host'],
        (int)$obsCfg['port'],
        (string)$obsCfg['password'],
        (int)($obsCfg['rpcVersion'] ?? 1)
    );

    $isStreaming = $obs->isStreaming();

    // Decidir acción
    if ($shouldStream && !$isStreaming) {
        $obs->startStream();
        logAction($pdo, 'START_STREAM', 'OK', "Streaming iniciado por scheduler. Ventana: {$start}–{$stop}");
        exit;
    }

    if (!$shouldStream && $isStreaming) {
        $obs->stopStream();
        logAction($pdo, 'STOP_STREAM', 'OK', "Streaming detenido por scheduler. Ventana: {$start}–{$stop}");
        exit;
    }

    // Sin cambios
    exit;

} catch (Throwable $e) {
    // Si OBS no está abierto, password mal, etc.
    logAction($pdo, 'STREAM_WS_ERROR', 'ERROR', $e->getMessage());
    exit(1);
}
