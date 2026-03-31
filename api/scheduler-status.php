<?php
declare(strict_types=1);

/**
 * GET /obs-panel/api/scheduler-status.php?token=...
 *
 * Endpoint de diagnóstico (solo lectura) - v2 (multi-slot):
 * - Calcula si ahora mismo estamos dentro de alguna franja activa del día (schedule_slots).
 * - Comprueba si el proceso OBS está corriendo.
 * - Calcula la siguiente acción (START o STOP) basándose en el horario.
 * - Devuelve últimos logs del action_log (si existe).
 *
 * Tabla esperada: schedule_slots
 *  - id (PK)
 *  - day_of_week (1..7) 1=Lunes ... 7=Domingo
 *  - start_time (TIME)
 *  - stop_time  (TIME)
 *  - enabled (0/1)
 *  - label (opcional)
 */

header('Content-Type: application/json; charset=utf-8');

try {
    // -----------------------------
    // (1) Autenticación por token
    // -----------------------------
    require __DIR__ . '/../lib/auth.php';
    require_api_token();

    // -----------------------------
    // (2) Zona horaria
    // -----------------------------
    // Ajusta si tu servidor no está en Costa Rica. Esto evita desfases en "hoy" y horas.
    // Si ya lo defines globalmente en php.ini o bootstrap, puedes omitirlo.
    date_default_timezone_set('America/Costa_Rica');

    // -----------------------------
    // (3) Conexión DB
    // -----------------------------
    $cfg = require __DIR__ . '/../config/db.php';

    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // -----------------------------
    // (4) Tiempo actual
    // -----------------------------
    $nowIso = date(DateTimeInterface::ATOM);
    $day = (int)date('N');        // 1=Lunes ... 7=Domingo
    $now = date('H:i:s');         // HH:MM:SS

    // -----------------------------
    // (5) Traer slots activos de HOY (ordenados)
    // -----------------------------
    $stToday = $pdo->prepare("
        SELECT id, day_of_week, start_time, stop_time, enabled, label
        FROM schedule_slots
        WHERE enabled = 1 AND day_of_week = :day
        ORDER BY start_time ASC, id ASC
    ");
    $stToday->execute(['day' => $day]);
    $todaySlots = $stToday->fetchAll();

    // -----------------------------
    // (6) Determinar si estamos dentro de una franja (slot actual)
    // -----------------------------
    $withinWindow = false;
    $currentSlot = null;

    foreach ($todaySlots as $slot) {
        $start = (string)$slot['start_time'];
        $stop  = (string)$slot['stop_time'];

        // Comparación string válida si es HH:MM:SS consistente (TIME en DB).
        if ($now >= $start && $now <= $stop) {
            $withinWindow = true;
            $currentSlot = $slot;
            break; // asumimos que no hay solapes (deberías prevenirlos en save)
        }
    }

    // -----------------------------
    // (7) Estado de OBS (proceso)
    // -----------------------------
    // Nota: OBS puede estar abierto sin transmitir, pero al menos confirma si está corriendo.
    // Añadimos comprobación doble por si el binario se llama "obs-studio".
    $obsRunning = false;
    $code1 = 1; $code2 = 1;

    exec("pgrep -x obs >/dev/null 2>&1", $out1, $code1);
    exec("pgrep -x obs-studio >/dev/null 2>&1", $out2, $code2);

    $obsRunning = ($code1 === 0) || ($code2 === 0);

    // Estado esperado por schedule (simple)
    $expectedState = $withinWindow ? 'RUNNING' : 'STOPPED';

    // -----------------------------
    // (8) Helper: construir ISO para un evento futuro
    // -----------------------------
    $buildIsoForDayTime = function (int $daysAhead, string $timeHHMMSS): string {
        $base = new DateTimeImmutable('today');
        $date = $base->modify("+{$daysAhead} day");
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date->format('Y-m-d') . ' ' . $timeHHMMSS);
        return $dt ? $dt->format(DateTimeInterface::ATOM) : (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
    };

    // -----------------------------
    // (9) Calcular next_action
    // -----------------------------
    // Reglas:
    // - Si estamos dentro de un slot => next_action = STOP a la hora stop del slot actual
    // - Si NO estamos dentro:
    //     - buscar el siguiente slot de HOY con start_time > now => next_action = START a ese start_time
    //     - si no hay más hoy => buscar el primer slot enabled en días siguientes (1..7) => START
    $nextAction = null;

    if ($withinWindow && $currentSlot) {
        $nextAction = [
            'action' => 'STOP',
            'time' => $buildIsoForDayTime(0, (string)$currentSlot['stop_time']),
            'day_of_week' => $day,
            'slot_id' => (int)$currentSlot['id'],
            'label' => $currentSlot['label'] ?? null,
        ];
    } else {
        // 9.1) Próximo slot de hoy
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
                'time' => $buildIsoForDayTime(0, (string)$nextToday['start_time']),
                'day_of_week' => $day,
                'slot_id' => (int)$nextToday['id'],
                'label' => $nextToday['label'] ?? null,
            ];
        } else {
            // 9.2) Buscar próximo día con slots enabled
            $getFirstSlotOfDay = function (int $d) use ($pdo): ?array {
                $st = $pdo->prepare("
                    SELECT id, day_of_week, start_time, stop_time, enabled, label
                    FROM schedule_slots
                    WHERE enabled = 1 AND day_of_week = :day
                    ORDER BY start_time ASC, id ASC
                    LIMIT 1
                ");
                $st->execute(['day' => $d]);
                $r = $st->fetch();
                return $r ?: null;
            };

            for ($ahead = 1; $ahead <= 7; $ahead++) {
                $d = (($day - 1 + $ahead) % 7) + 1;
                $sch = $getFirstSlotOfDay($d);
                if ($sch) {
                    $nextAction = [
                        'action' => 'START',
                        'time' => $buildIsoForDayTime($ahead, (string)$sch['start_time']),
                        'day_of_week' => (int)$sch['day_of_week'],
                        'slot_id' => (int)$sch['id'],
                        'label' => $sch['label'] ?? null,
                    ];
                    break;
                }
            }
        }
    }

    // -----------------------------
    // (10) Logs recientes (si existe action_log)
    // -----------------------------
    // Para no fallar si aún no existe la tabla, la comprobamos primero.
    $logs = [];
    $hasActionLog = false;

    try {
        $chk = $pdo->query("SHOW TABLES LIKE 'action_log'")->fetch();
        $hasActionLog = (bool)$chk;
    } catch (Throwable $e) {
        $hasActionLog = false;
    }

    if ($hasActionLog) {
        // Selecciona columnas concretas si las conoces; aquí mantenemos compatibilidad.
        $logs = $pdo->query("SELECT * FROM action_log ORDER BY id DESC LIMIT 10")->fetchAll();
    }

    // -----------------------------
    // (11) Respuesta JSON
    // -----------------------------
    echo json_encode([
        'ok' => true,
        'time' => $nowIso,
        'day_of_week' => $day,
        'now' => $now,

        // slots del día (útil para depurar)
        'today_slots' => $todaySlots,

        // estado
        'within_window' => $withinWindow,
        'current_slot' => $currentSlot,
        'obs_running' => $obsRunning,
        'expected_state' => $expectedState,

        // próxima acción
        'next_action' => $nextAction,

        // logs
        'recent_logs' => $logs,
    ], JSON_UNESCAPED_SLASHES);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_SLASHES);
}
