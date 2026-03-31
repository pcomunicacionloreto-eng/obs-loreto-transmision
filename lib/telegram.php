<?php
declare(strict_types=1);

/**
 * telegram_send(): envía un mensaje por Telegram.
 * - Lee credenciales desde /var/www/obs-panel-config/telegram.php
 * - Retorna true si el envío fue OK, false en caso contrario.
 */
function telegram_send(string $text): bool
{
    $cfgPath = '/var/www/html/obs-panel/telegram.php';
    if (!is_file($cfgPath)) return false;

    $cfg = require $cfgPath;
    if (empty($cfg['enabled'])) return false;

    $token = (string)($cfg['bot_token'] ?? '');
    $chatId = (string)($cfg['chat_id'] ?? '');
    $timeout = (int)($cfg['timeout'] ?? 6);

    if ($token === '' || $chatId === '') return false;

    $url = "https://api.telegram.org/bot{$token}/sendMessage";
    $payload = [
        'chat_id' => $chatId,
        'text' => $text,
        'disable_web_page_preview' => true,
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => $timeout,
        CURLOPT_TIMEOUT => $timeout,
    ]);

    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false || $err) return false;
    return ($code >= 200 && $code < 300);
}
