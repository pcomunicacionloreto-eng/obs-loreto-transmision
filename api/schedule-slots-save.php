<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function fail(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_SLASHES);
    exit;
}

function normTime(string $t): string {
    // Acepta "HH:MM" o "HH:MM:SS" y devuelve "HH:MM:SS"
    $t = trim($t);
    if (preg_match('/^\d{2}:\d{2}$/', $t)) return $t . ':00';
    if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $t)) return $t;
    fail("Hora inválida: {$t}. Usa HH:MM o HH:MM:SS");
}

try {
    require __DIR__ . '/../lib/auth.php';
    require_api_token();

    $raw = file_get_contents('php://input');
    $in = json_decode($raw, true);
    if (!$in) fail('JSON inválido');

    $id = isset($in['id']) && $in['id'] !== '' ? (int)$in['id'] : null;
    $day = (int)($in['day_of_week'] ?? 0);
    if ($day < 1 || $day > 7) fail('day_of_week debe ser 1..7');

    $start = normTime((string)($in['start_time'] ?? ''));
    $stop  = normTime((string)($in['stop_time'] ?? ''));
    if ($start >= $stop) fail('start_time debe ser menor que stop_time');

    $enabled = (int)($in['enabled'] ?? 0);
    $enabled = $enabled === 1 ? 1 : 0;

    $label = trim((string)($in['label'] ?? ''));
    if ($label === '') $label = null;
    if ($label !== null && mb_strlen($label) > 60) fail('label máximo 60 caracteres');

    $cfg = require __DIR__ . '/../config/db.php';
    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Anti-solapes: si enabled=1, no permitimos que se cruce con otras franjas enabled del mismo día.
    // Solape existe si: NOT (new_stop <= old_start OR new_start >= old_stop)
    if ($enabled === 1) {
        $sql = "
            SELECT COUNT(*) c
            FROM schedule_slots
            WHERE day_of_week = :day AND enabled = 1
              AND NOT (:stop <= start_time OR :start >= stop_time)
        ";
        $params = ['day' => $day, 'start' => $start, 'stop' => $stop];

        if ($id !== null) {
            $sql .= " AND id <> :id";
            $params['id'] = $id;
        }

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $c = (int)$st->fetchColumn();

        if ($c > 0) {
            fail('Solape detectado: ya existe otra franja activa que se cruza con ese horario. Ajusta horas o desactiva la otra franja.');
        }
    }

    if ($id === null) {
        $st = $pdo->prepare("
            INSERT INTO schedule_slots(day_of_week, start_time, stop_time, enabled, label)
            VALUES(:day, :start, :stop, :enabled, :label)
        ");
        $st->execute([
            'day' => $day,
            'start' => $start,
            'stop' => $stop,
            'enabled' => $enabled,
            'label' => $label,
        ]);

        echo json_encode(['ok' => true, 'mode' => 'insert', 'id' => (int)$pdo->lastInsertId()], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $st = $pdo->prepare("
        UPDATE schedule_slots
        SET day_of_week=:day, start_time=:start, stop_time=:stop, enabled=:enabled, label=:label
        WHERE id=:id
        LIMIT 1
    ");
    $st->execute([
        'id' => $id,
        'day' => $day,
        'start' => $start,
        'stop' => $stop,
        'enabled' => $enabled,
        'label' => $label,
    ]);

    echo json_encode(['ok' => true, 'mode' => 'update', 'id' => $id], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES);
}
