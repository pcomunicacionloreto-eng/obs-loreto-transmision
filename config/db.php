<?php
declare(strict_types=1);

// Load environment variables
require_once __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

return [
    'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
    'db' => $_ENV['DB_NAME'] ?? 'obs_panel',
    'user' => $_ENV['DB_USER'] ?? 'obs_user',
    'pass' => $_ENV['DB_PASS'] ?? '',
    'charset' => 'utf8mb4',
];
