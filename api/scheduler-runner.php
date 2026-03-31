<?php
declare(strict_types=1);

/**
 * scheduler-runner.php (v3 - decide por estado REAL de streaming)
 *
 * Uso (CLI):
 *   php /var/www/html/obs-panel/api/scheduler-runner.php
 *
 * Recomendación: ejecutarlo por cron cada minuto.
 *
 * Qué hace:
 * - Lee schedule_slots (múltiples franjas por día).
 * - Determina si ahora mismo debe estar RUNNING o STOPPED.
 * - Comprueba si OBS está corriendo (pgrep obs / obs-studio) => SOLO diagnóstico.
 * - Consulta estado real de transmisión por OBS WebSocket (isStreaming) => VERDAD para decidir.
 * - Si hay discrepancia:
 *     - RUNNING esperado y streaming=false => stream-start.php
 *     - STOPPED esperado y streaming=true  => stream-stop.php
 * - Registra el resultado en action_log.
 * - Aplica cooldown para evitar bucles de START/STOP.
 *
 * Requisitos:
 * - Tabla schedule_slots ya creada y poblada.
 * - Tabla action_log existente con columnas:
 *     id (PK), action (varchar), event_time (datetime), message (text), result (varchar)
 */

date_default_timezone_set('America/Costa_Rica');

// -----------------------------
// Ajustes operativos
// -----------------------------
$COOLDOWN_SECONDS = 120; // evita repetir START/STOP en bucle
$STREAM_START = __DIR__ . '/stream-start.php';
$STREAM_STOP  = __DIR__ . '/stream-stop.php';

// -----------------------------
// Conexión DB
// -----------------------------
$cfg = require __DIR__ . '/../config/db.php';
$dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";

$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// -----------------------------
// Logger compatible con tu action_log actual
// -----------------------------
$log = function(string $action, string $result, string $message = '') use ($pdo): void {
    $st = $pdo->prepare("
        INSERT INTO action_log (action, result, message, event_time)
        VALUES (:action, :result, :message, NOW())
    ");
    $st->execute([
        'action'  => $action,
        'result'  => $result,
        'message' => $message,
    ]);
};

// -----------------------------
// Última acción para cooldown
// -----------------------------
$lastAction = function() use ($pdo): ?array {
    $st = $pdo->query("SELECT id, action, result, event_time FROM action_log ORDER BY id DESC LIMIT 1");
    $r = $st->fetch();
    return $r ?: null;
};

// -----------------------------
// Comprobar si OBS está corriendo (diagnóstico)
// -----------------------------
$obsProcessRunning = function(): bool {
    $code1 = 1; $code2 = 1;
    exec("pgrep -x obs >/dev/null 2>&1", $o1, $code1);
    exec("pgrep -x obs-studio >/dev/null 2>&1", $o2, $code2);
    return ($code1 === 0) || ($code2 === 0);
};

// -----------------------------
// Obtener slots activos de HOY
// -----------------------------
$getTodaySlots = function(int $day) use ($pdo): array {
    $st = $pdo->prepare("
        SELECT id, day_of_week, start_time, stop_time, enabled, label
        FROM schedule_slots
        WHERE enabled=1 AND day_of_week=:day
        ORDER BY start_time ASC, id ASC
    ");
    $st->execute(['day' => $day]);
    return $st->fetchAll() ?: [];
};

// -----------------------------
// Primer slot enabled de un día (para “próximo start”)
// -----------------------------
$getFirstSlotOfDay = function(int $day) use ($pdo): ?array {
    $st = $pdo->prepare("
        SELECT id, day_of_week, start_time, stop_time, enabled, label
        FROM schedule_slots
        WHERE enabled=1 AND day_of_week=:day
        ORDER BY start_time ASC, id ASC
        LIMIT 1
    ");
    $st->execute(['day' => $day]);
    $r = $st->fetch();
    return $r ?: null;
};

// -----------------------------
// Estado real de streaming por OBS WebSocket (la verdad)
// -----------------------------
$getStreamingState = function(): array {
    // devuelve: [ 'ok' => bool, 'streaming' => ?bool, 'error' => ?string ]
    try {
        $obsCfg = require __DIR__ . '/../config/obs.php';
        require __DIR__ . '/../lib/obsws.php';

        $obs = new ObsWs(
            (string)$obsCfg['host'],
            (int)$obsCfg['port'],
            (string)$obsCfg['password'],
            (int)($obsCfg['rpcVersion'] ?? 1)
        );

        return ['ok' => true, 'streaming' => (bool)$obs->isStreaming(), 'error' => null];
    } catch (Throwable $e) {
        return ['ok' => false, 'streaming' => null, 'error' => $e->getMessage()];
    }
};

// -----------------------------
// 1) Tiempo actual
// -----------------------------
$day = (int)date('N');  // 1..7
$now = date('H:i:s');   // HH:MM:SS

// -----------------------------
// 2) Determinar slot actual (si existe) y expectedState
// -----------------------------
$todaySlots = $getTodaySlots($day);

$within = false;
$currentSlot = null;

foreach ($todaySlots as $slot) {
    $start = (string)$slot['start_time'];
    $stop  = (string)$slot['stop_time'];
    if ($now >= $start && $now <= $stop) {
        $within = true;
        $currentSlot = $slot;
        break; // asumimos que no hay solapes
    }
}

$expectedState = $within ? 'RUNNING' : 'STOPPED';
$obsProc = $obsProcessRunning();

// Estado real streaming (WS)
$ws = $getStreamingState();
$streaming = $ws['streaming']; // bool|null

// Si no podemos consultar WS, actuamos conservador: NO tocar START/STOP
if ($ws['ok'] !== true) {
    $msg = "WS no disponible. expected={$expectedState}, streaming=null, obs_process=" . ($obsProc ? '1' : '0')
         . "; now={$now}; ws_error=" . ($ws['error'] ?? 'unknown');
    $log('NOOP', 'SKIP', $msg);
    exit(0);
}

// -----------------------------
// 3) Calcular próxima acción teórica (solo para logging)
// -----------------------------
$nextAction = null;

if ($within && $currentSlot) {
    $nextAction = [
        'action' => 'STOP',
        'slot_id' => (int)$currentSlot['id'],
        'label' => $currentSlot['label'] ?? null,
    ];
} else {
    // próximo slot de hoy
    $nextToday = null;
    foreach ($todaySlots as $slot) {
        if ($now < (string)$slot['start_time']) {
            $nextToday = $slot;
            break;
        }
    }

    if ($nextToday) {
        $nextAction = [
            'action' => 'START',
            'slot_id' => (int)$nextToday['id'],
            'label' => $nextToday['label'] ?? null,
        ];
    } else {
        // buscar primer slot en días siguientes
        for ($ahead = 1; $ahead <= 7; $ahead++) {
            $d = (($day - 1 + $ahead) % 7) + 1;
            $sch = $getFirstSlotOfDay($d);
            if ($sch) {
                $nextAction = [
                    'action' => 'START',
                    'slot_id' => (int)$sch['id'],
                    'label' => $sch['label'] ?? null,
                    'day_of_week' => (int)$sch['day_of_week'],
                ];
                break;
            }
        }
    }
}

// -----------------------------
// 4) Cooldown (evita loops)
// -----------------------------
$last = $lastAction();
if ($last && in_array((string)$last['action'], ['START', 'STOP'], true)) {
    $lastTs = strtotime((string)$last['event_time']);
    if ($lastTs !== false) {
        $delta = time() - $lastTs;
        if ($delta < $COOLDOWN_SECONDS) {
            $msg = "Cooldown activo ({$delta}s < {$COOLDOWN_SECONDS}s). expected={$expectedState}, streaming=" . ($streaming ? '1' : '0')
                 . ", obs_process=" . ($obsProc ? '1' : '0')
                 . "; now={$now}; next=" . json_encode($nextAction);
            $log('NOOP', 'SKIP', $msg);
            exit(0);
        }
    }
}

// -----------------------------
// 5) Decisión START/STOP (CORREGIDO)
// -----------------------------
// START solo si expected RUNNING y streaming=false
if ($expectedState === 'RUNNING' && $streaming === false) {
    if (!is_file($STREAM_START)) {
        $log('START', 'FAIL', "No existe el script: {$STREAM_START}");
        exit(1);
    }

    $t0 = microtime(true);
    $cmd = "php " . escapeshellarg($STREAM_START) . " 2>&1";

    $out = [];
    $code = 0;
    exec($cmd, $out, $code);

    $elapsedMs = (int)round((microtime(true) - $t0) * 1000);

    $msg = "expected={$expectedState}; streaming_before=0; obs_process=" . ($obsProc ? '1' : '0') . "; now={$now}; slot="
         . ($currentSlot ? ((int)$currentSlot['id'] . ' ' . ($currentSlot['label'] ?? '')) : 'null')
         . "\ncmd={$cmd}\nexit={$code}\nms={$elapsedMs}\noutput:\n" . implode("\n", $out);

    $log('START', $code === 0 ? 'OK' : 'FAIL', $msg);
    exit($code === 0 ? 0 : 1);
}

// STOP solo si expected STOPPED y streaming=true
if ($expectedState === 'STOPPED' && $streaming === true) {
    if (!is_file($STREAM_STOP)) {
        $log('STOP', 'FAIL', "No existe el script: {$STREAM_STOP}");
        exit(1);
    }

    $t0 = microtime(true);
    $cmd = "php " . escapeshellarg($STREAM_STOP) . " 2>&1";

    $out = [];
    $code = 0;
    exec($cmd, $out, $code);

    $elapsedMs = (int)round((microtime(true) - $t0) * 1000);

    $msg = "expected={$expectedState}; streaming_before=1; obs_process=" . ($obsProc ? '1' : '0') . "; now={$now}; current_slot="
         . ($currentSlot ? ((int)$currentSlot['id'] . ' ' . ($currentSlot['label'] ?? '')) : 'null')
         . "\ncmd={$cmd}\nexit={$code}\nms={$elapsedMs}\noutput:\n" . implode("\n", $out);

    $log('STOP', $code === 0 ? 'OK' : 'FAIL', $msg);
    exit($code === 0 ? 0 : 1);
}

// -----------------------------
// 6) No hay acción requerida
// -----------------------------
$msg = "Sin acción. expected={$expectedState}, streaming=" . ($streaming ? '1' : '0')
     . ", obs_process=" . ($obsProc ? '1' : '0')
     . "; now={$now}; current_slot=" . ($currentSlot ? ((int)$currentSlot['id'] . ' ' . ($currentSlot['label'] ?? '')) : 'null')
     . "; next=" . json_encode($nextAction);

$log('NOOP', 'OK', $msg);
exit(0);
