<?php
declare(strict_types=1);

/**
 * Devuelve el estado "actual" del sistema:
 * - día/hora actual
 * - si según BD deberíamos estar "en ventana"
 * - si OBS está corriendo (pgrep)
 * - último evento del action_log
 */

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/../lib/auth.php';
require_api_token();

$cfg = require __DIR__ . '/../config/db.php';

try {
    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // 1=Lunes ... 7=Domingo
    $day = (int)date('N');
    $now = date('H:i:s');

    // Tomamos el horario del día
    $stmt = $pdo->prepare("
        SELECT start_time, stop_time, enabled
        FROM schedule
        WHERE day_of_week = :day AND enabled=1
        LIMIT 1
    ");
    $stmt->execute(['day' => $day]);
    $row = $stmt->fetch();

    $shouldRun = false;
    $start = null;
    $stop  = null;

    if ($row) {
        $start = $row['start_time'];
        $stop  = $row['stop_time'];
        $shouldRun = ($now >= $start && $now <= $stop);
    }

    // OBS corriendo (proceso)
    $code = 0;
    exec("pgrep -x obs >/dev/null 2>&1", $out, $code);
    $obsRunning = ($code === 0);

    // Último log
    $last = $pdo->query("SELECT * FROM action_log ORDER BY id DESC LIMIT 1")->fetch();

    echo json_encode([
        'ok' => true,
        'time' => date('c'),
        'day_of_week' => $day,
        'now' => $now,
        'schedule_today' => [
            'start' => $start,
            'stop'  => $stop,
            'enabled' => (bool)($row['enabled'] ?? false),
        ],
        'should_run' => $shouldRun,
        'obs_running' => $obsRunning,
        'last_action' => $last ?: null,
    ], JSON_UNESCAPED_SLASHES);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES);
}
