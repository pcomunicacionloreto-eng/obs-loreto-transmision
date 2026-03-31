<?php
// Load environment variables -- este archivo no se esta usando---
require_once __DIR__ . '/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

return [
  'enabled' => true,
  'bot_token' => $_ENV['TELEGRAM_BOT_TOKEN'] ?? '',
  'chat_id' => 'loreto_stream_bot',
  'timeout' => 6,
];
