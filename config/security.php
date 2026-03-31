<?php
declare(strict_types=1);

// Load environment variables
require_once __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

/**
 * Seguridad básica del API.
 * - api_token: token estático que deben enviar los endpoints para ejecutar acciones.
 *   Genera uno largo y aleatorio.
 */
return [
    'api_token' => $_ENV['API_TOKEN'] ?? '3ebe444fb78c563418f96b5d2fca02c77224145218deb612d6e3ca74434f3e22',
];
