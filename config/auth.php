<?php
declare(strict_types=1);

/**
 * Valida el token de API.
 * Acepta token por:
 * - Header: X-API-Token: <token>
 * - Query : ?token=<token>
 *
 * Si el token no es válido, responde 401 y termina.
 */
function require_api_token(): void
{
    $sec = require __DIR__ . '/../config/security.php';
    $expected = (string)($sec['api_token'] ?? '');

    // Token en header (mejor práctica)
    $headerToken = '';
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            // Algunos servidores normalizan mayúsculas/minúsculas distinto
            foreach ($headers as $k => $v) {
                if (strtolower((string)$k) === 'x-api-token') {
                    $headerToken = (string)$v;
                    break;
                }
            }
        }
    }

    // Token en query string (útil para pruebas rápidas)
    $queryToken = isset($_GET['token']) ? (string)$_GET['token'] : '';

    $provided = $headerToken !== '' ? $headerToken : $queryToken;

    // Comparación en tiempo constante (evita ataques timing)
    $ok = ($expected !== '' && $provided !== '' && hash_equals($expected, $provided));

    if (!$ok) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'error' => 'Unauthorized',
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }
}