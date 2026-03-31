<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function fail(string $msg, int $code=400): void {
    http_response_code($code);
    echo json_encode(['ok'=>false,'error'=>$msg], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    require __DIR__ . '/../lib/auth.php';
    require_api_token();

    $raw = file_get_contents('php://input');
    $in = json_decode($raw, true);
    if (!$in) fail('JSON inválido');

    $id = (int)($in['id'] ?? 0);
    if ($id <= 0) fail('id inválido');

    $cfg = require __DIR__ . '/../config/db.php';
    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $st = $pdo->prepare("DELETE FROM schedule_slots WHERE id=:id LIMIT 1");
    $st->execute(['id' => $id]);

    echo json_encode(['ok'=>true], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>$e->getMessage()], JSON_UNESCAPED_SLASHES);
}
