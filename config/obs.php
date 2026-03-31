<?php
declare(strict_types=1);

// Load environment variables
require_once __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

/**
 * Configuración OBS WebSocket
 * - host: normalmente 127.0.0.1 (PHP corre en la misma máquina que OBS)
 * - port: por defecto 4455
 * - password: la contraseña configurada en OBS → Herramientas → Ajustes del servidor WebSocket
 */
return [
    'host' => $_ENV['OBS_HOST'] ?? '127.0.0.1',
    'port' => (int)($_ENV['OBS_PORT'] ?? 4455),
    'password' => $_ENV['OBS_PASSWORD'] ?? '',
];
