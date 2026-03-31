<?php
declare(strict_types=1);

/**
 * POST /obs-panel/api/schedule-save.php?token=...
 * Body JSON:
 * {
 *   "day_of_week": 1..7,
 *   "start_time": "06:55" o "06:55:00",
 *   "stop_time":  "07:45" o "07:45:00",
 *   "enabled": 0|1
 * }
 *
 * Respuesta:
 * { ok:true, mode:"insert"|"update", row:{...} }
 */

header('Content-Type: application/json; charset=utf-8');

try {
    // -----------------------------
    // (1) Autenticación por token
    // -----------------------------
    require __DIR__ . '/../lib/auth.php';
    require_api_token();

    // -----------------------------
    // (2) Cargar configuración DB
    // -----------------------------
    $cfg = require __DIR__ . '/../config/db.php';
    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // -----------------------------
    // (3) Leer y validar JSON
    // -----------------------------
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);

    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'JSON inválido'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $day = isset($data['day_of_week']) ? (int)$data['day_of_week'] : 0;
    $enabled = isset($data['enabled']) ? (int)$data['enabled'] : -1;

    $startIn = isset($data['start_time']) ? trim((string)$data['start_time']) : '';
    $stopIn  = isset($data['stop_time'])  ? trim((string)$data['stop_time'])  : '';

    // day_of_week: 1..7
    if ($day < 1 || $day > 7) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'day_of_week debe ser un entero entre 1 y 7'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // enabled: 0|1
    if (!in_array($enabled, [0, 1], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'enabled debe ser 0 o 1'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // -----------------------------
    // (4) Normalizar hora a HH:MM:SS
    // -----------------------------
    // Aceptamos "HH:MM" o "HH:MM:SS".
    $normalizeTime = function(string $t): string {
        // Permite 00:00 a 23:59 y segundos opcionales
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $t)) {
            throw new InvalidArgumentException("Hora inválida: {$t}. Formato esperado HH:MM o HH:MM:SS");
        }
        return (strlen($t) === 5) ? ($t . ':00') : $t;
    };

    // Si enabled=0, permitimos guardar igualmente horas (por simplicidad),
    // pero si quieres, podrías permitir start/stop vacíos cuando enabled=0.
    // Aquí lo mantenemos consistente: siempre requiere horas válidas.
    $start = $normalizeTime($startIn);
    $stop  = $normalizeTime($stopIn);

    // -----------------------------
    // (5) Validación lógica start < stop
    // -----------------------------
    // Para ventanas dentro del mismo día. Si quieres soportar cruce de medianoche,
    // habría que adaptar esta regla.
    if ($start >= $stop) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'start_time debe ser menor que stop_time'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // -----------------------------
    // (6) Detectar si existe fila para ese día
    // -----------------------------
    $st = $pdo->prepare("SELECT day_of_week FROM schedule WHERE day_of_week = :day LIMIT 1");
    $st->execute(['day' => $day]);
    $exists = (bool)$st->fetch();

    // -----------------------------
    // (7) Insert o Update (UPSERT)
    // -----------------------------
    // Opción A: si tienes UNIQUE(day_of_week), puedes hacer un solo query:
    //
    // INSERT INTO schedule(day_of_week,start_time,stop_time,enabled)
    // VALUES(:day,:start,:stop,:enabled)
    // ON DUPLICATE KEY UPDATE
    //   start_time=VALUES(start_time),
    //   stop_time=VALUES(stop_time),
    //   enabled=VALUES(enabled);
    //
    // En este ejemplo uso el approach "exists -> update else insert"
    // para poder devolver mode con certeza sin depender de ROW_COUNT.
    if ($exists) {
        $u = $pdo->prepare("
            UPDATE schedule
            SET start_time = :start,
                stop_time  = :stop,
                enabled    = :enabled
            WHERE day_of_week = :day
            LIMIT 1
        ");
        $u->execute([
            'start' => $start,
            'stop' => $stop,
            'enabled' => $enabled,
            'day' => $day,
        ]);
        $mode = 'update';
    } else {
        $i = $pdo->prepare("
            INSERT INTO schedule (day_of_week, start_time, stop_time, enabled)
            VALUES (:day, :start, :stop, :enabled)
        ");
        $i->execute([
            'day' => $day,
            'start' => $start,
            'stop' => $stop,
            'enabled' => $enabled,
        ]);
        $mode = 'insert';
    }

    // -----------------------------
    // (8) Devolver la fila resultante
    // -----------------------------
    $r = $pdo->prepare("SELECT * FROM schedule WHERE day_of_week = :day LIMIT 1");
    $r->execute(['day' => $day]);
    $row = $r->fetch();

    echo json_encode([
        'ok' => true,
        'mode' => $mode,
        'row' => $row,
    ], JSON_UNESCAPED_SLASHES);

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES);
}
