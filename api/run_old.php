<?php
declare(strict_types=1);

$cfg = require __DIR__ . '/../config/db.php';

$dsn = "mysql:host={$cfg['host']};dbname={$cfg['db']};charset={$cfg['charset']}";
$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// 1=Lunes ... 7=Domingo
$day = (int)date('N');
$now = date('H:i:s');

$stmt = $pdo->prepare("
  SELECT start_time, stop_time
  FROM schedule
  WHERE enabled=1 AND day_of_week = :day
  LIMIT 1
");
$stmt->execute(['day' => $day]);
$row = $stmt->fetch();

$shouldRun = false;
if ($row) {
  $start = $row['start_time'];
  $stop  = $row['stop_time'];
  $shouldRun = ($now >= $start && $now <= $stop);
}

function isObsRunning(): bool {
  $out = [];
  $code = 0;
  exec("pgrep -x obs >/dev/null 2>&1", $out, $code);
  return $code === 0;
}

function logAction(PDO $pdo, string $action, string $result, string $message=''): void {
  $stmt = $pdo->prepare("INSERT INTO action_log (event_time, action, result, message) VALUES (NOW(),?,?,?)");
  $stmt->execute([$action, $result, $message]);
}

$running = isObsRunning();

if ($shouldRun && !$running) {
  // Inicia OBS en background
  exec("nohup obs >/dev/null 2>&1 &");
  logAction($pdo, 'START_OBS', 'OK', 'OBS iniciado por scheduler');
  exit;
}

if (!$shouldRun && $running) {
  // Cierra OBS (MVP: kill; luego lo hacemos limpio)
  exec("pkill obs >/dev/null 2>&1");
  logAction($pdo, 'STOP_OBS', 'OK', 'OBS detenido por scheduler');
  exit;
}

// Sin cambios
exit;
