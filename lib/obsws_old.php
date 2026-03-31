<?php
declare(strict_types=1);

/**
 * Cliente PHP para hablar con OBS mediante obs-websocket (OBS 28+ / OBS 30).
 * Usa la librería "textalk/websocket" instalada por Composer.
 *
 * Flujo del protocolo (resumen):
 * 1) Conectas al ws://host:port
 * 2) OBS envía "Hello" (op=0) con rpcVersion y (si procede) datos de auth (salt+challenge)
 * 3) El cliente envía "Identify" (op=1) con rpcVersion y auth calculada si hay password
 * 4) OBS responde "Identified" (op=2)
 * 5) Ya puedes enviar requests (op=6) y recibir responses (op=7)
 */

require __DIR__ . '/../vendor/autoload.php';

use WebSocket\Client;

final class ObsWs
{
    private string $url;
    private string $password;

    /**
     * @param string $host Normalmente 127.0.0.1 si PHP corre en la misma máquina que OBS
     * @param int    $port Puerto del servidor websocket de OBS (por defecto 4455)
     * @param string $password Password configurada en OBS (si activaste autenticación)
     */
    public function __construct(string $host = '127.0.0.1', int $port = 4455, string $password = '')
    {
        $this->url = "ws://{$host}:{$port}";
        $this->password = $password;
    }

    /**
     * Abre conexión WS, hace el handshake lógico de OBS (Hello/Identify/Identified)
     * y devuelve un cliente listo para enviar requests.
     */
    private function connect(): Client
    {
        // Conectar al WebSocket
        $client = new Client($this->url, [
            'timeout' => 3, // segundos (si se queda colgado, sube/baja esto)
        ]);

        // 1) Esperamos el mensaje "Hello" (op=0)
        $helloRaw = $client->receive();
        $hello = json_decode($helloRaw, true);

        if (!is_array($hello) || ($hello['op'] ?? null) !== 0) {
            throw new RuntimeException("OBS: Hello inválido. Raw: {$helloRaw}");
        }

        // Versión del protocolo RPC
        $rpcVersion = (int)($hello['d']['rpcVersion'] ?? 1);

        // Si la autenticación está activa, OBS manda salt y challenge
        $auth = $hello['d']['authentication'] ?? null;

        // 2) Construimos "Identify" (op=1)
        $identify = [
            'op' => 1,
            'd'  => [
                'rpcVersion' => $rpcVersion,
            ],
        ];

        // Si OBS exige auth, calculamos la respuesta
        if (is_array($auth) && !empty($auth['salt']) && !empty($auth['challenge'])) {
            if ($this->password === '') {
                throw new RuntimeException("OBS requiere password WebSocket, pero no se configuró en el cliente.");
            }

            $identify['d']['authentication'] = $this->makeAuthResponse(
                $this->password,
                (string)$auth['salt'],
                (string)$auth['challenge']
            );
        }

        // Enviamos Identify
        $client->send(json_encode($identify, JSON_UNESCAPED_SLASHES));

        // 3) Esperamos "Identified" (op=2)
        // OJO: OBS puede enviar eventos (op=5) si están suscritos.
        // En Identify no estamos suscribiendo a eventos, así que debería llegar op=2 directamente.
        $identifiedRaw = $client->receive();
        $identified = json_decode($identifiedRaw, true);

        if (!is_array($identified) || ($identified['op'] ?? null) !== 2) {
            throw new RuntimeException("OBS: Identify falló. Raw: {$identifiedRaw}");
        }

        return $client;
    }

    /**
     * Calcula el string de autenticación según obs-websocket 5.x:
     * secret = base64( sha256(password + salt) )
     * auth   = base64( sha256(secret + challenge) )
     */
    private function makeAuthResponse(string $password, string $salt, string $challenge): string
    {
        $secret = base64_encode(hash('sha256', $password . $salt, true));
        return base64_encode(hash('sha256', $secret . $challenge, true));
    }

    /**
     * Envía una request a OBS y devuelve responseData (si existe).
     * Lanza excepción si OBS responde con error.
     */
    public function request(string $requestType, array $requestData = []): array
    {
        $client = $this->connect();

        // requestId: identificador único para correlacionar respuesta
        $requestId = $requestType . '_' . bin2hex(random_bytes(4));

        // op=6 => Request
        $payload = [
            'op' => 6,
            'd'  => [
                'requestType' => $requestType,
                'requestId'   => $requestId,
                'requestData' => (object)$requestData,
            ],
        ];

        $client->send(json_encode($payload, JSON_UNESCAPED_SLASHES));

        // op=7 => RequestResponse
        // OBS podría enviar otros mensajes entre medias, pero para requests simples,
        // normalmente responde directo.
        $raw = $client->receive();
        $msg = json_decode($raw, true);

        $client->close();

        if (!is_array($msg) || ($msg['op'] ?? null) !== 7) {
            throw new RuntimeException("OBS: respuesta inválida a {$requestType}. Raw: {$raw}");
        }

        $d = $msg['d'] ?? [];
        $status = $d['requestStatus'] ?? [];

        if (($status['result'] ?? false) !== true) {
            $code = $status['code'] ?? 'Unknown';
            $comment = $status['comment'] ?? 'Sin detalle';
            throw new RuntimeException("OBS: {$requestType} falló: {$code} - {$comment}");
        }

        // Si la request devuelve datos, van en responseData
        return $d['responseData'] ?? [];
    }

    // Helpers “amistosos” (para no escribir requestType cada vez)
    public function startStream(): void
{
    $this->request('StartStream');
}

public function stopStream(): void
{
    $this->request('StopStream');
}

public function isStreaming(): bool
{
    $res = $this->request('GetStreamStatus');
    return !empty($res['outputActive']);
}

    public function startRecord(): void
    {
        $this->request('StartRecord');
    }

    public function stopRecord(): void
    {
        $this->request('StopRecord');
    }

    public function getRecordStatus(): array
    {
        return $this->request('GetRecordStatus');
    }

    public function setScene(string $sceneName): void
    {
        $this->request('SetCurrentProgramScene', ['sceneName' => $sceneName]);
    }
}
