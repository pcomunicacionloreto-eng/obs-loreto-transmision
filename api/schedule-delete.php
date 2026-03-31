<?php
declare(strict_types=1);

/**
 * Elimina el registro schedule de un día.
 * Entrada (POST JSON): {"day_of_week": 1..7}
 */

header('Content-Type: application/json; charset=utf-8');
/*
require __DIR__ . '/../lib/auth.php';
require_api_token();
*/
$cfg = require __DIR__ . '/../config/db.php';

try {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw ?: '', true);
    if (!is_array($input)) throw new InvalidArgumentException('Body JSON inválido');

    $day = (int)($input['day_of_week'] ?? 0);
    if ($day < 1 || $day > 7) throw new InvalidArgumentException('day_of_week debe ser 1..7');

    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $stmt = $pdo->prepare("DELETE FROM schedule WHERE day_of_week = :day");
    $stmt->execute(['day' => $day]);

    echo json_encode(['ok' => true, 'day_of_week' => $day], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES);
}
