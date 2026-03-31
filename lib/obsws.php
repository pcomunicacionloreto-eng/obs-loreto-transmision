<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use WebSocket\Client;

/**
 * Cliente OBS WebSocket v5 (RPC v1)
 * - Conecta
 * - Handshake Hello -> Identify (con auth si aplica)
 * - Requests op=6 y espera RequestResponse op=7
 *
 * Métodos que nos interesan para streaming:
 * - startStream()
 * - stopStream()
 * - getStreamStatus()
 * - isStreaming()
 */
final class ObsWs
{
    private string $host;
    private int $port;
    private string $password;
    private int $rpcVersion;

    private ?Client $ws = null;
    private bool $identified = false;

    public function __construct(string $host, int $port, string $password, int $rpcVersion = 1)
    {
        $this->host = $host;
        $this->port = $port;
        $this->password = $password;
        $this->rpcVersion = $rpcVersion;
    }

    /**
     * Abre WS, recibe Hello y hace Identify (con auth si la requiere).
     */
    public function connect(): void
    {
        if ($this->ws) return;

        $url = "ws://{$this->host}:{$this->port}";
        $this->ws = new Client($url, [
            'timeout' => 3,
        ]);

        // 1) Recibimos Hello (op=0)
        $hello = $this->recvJson();
        if (($hello['op'] ?? null) !== 0) {
            throw new RuntimeException('OBS WS: no llegó Hello (op=0)');
        }

        $d = $hello['d'] ?? [];
        $auth = $d['authentication'] ?? null;

        // 2) Construir Identify (op=1)
        $identify = [
            'op' => 1,
            'd' => [
                'rpcVersion' => $this->rpcVersion,
            ],
        ];

        // Si OBS requiere auth, calcular authentication string
        if (is_array($auth) && !empty($auth['challenge']) && !empty($auth['salt'])) {
            $identify['d']['authentication'] = $this->computeAuth(
                $this->password,
                (string)$auth['salt'],
                (string)$auth['challenge']
            );
        }

        $this->sendJson($identify);

        // 3) Esperar Identified (op=2)
        $identified = $this->recvJson();
        if (($identified['op'] ?? null) !== 2) {
            $msg = json_encode($identified, JSON_UNESCAPED_SLASHES);
            throw new RuntimeException("OBS WS: Identify no confirmado (esperaba op=2). Recibido: {$msg}");
        }

        $this->identified = true;
    }

    /**
     * Para cerrar la conexión limpia si la necesitas.
     */
    public function close(): void
    {
        $this->ws = null;
        $this->identified = false;
    }

    // =========================
    // Streaming API (lo nuevo)
    // =========================

    /**
     * Inicia streaming (usa la configuración de OBS: servicio Facebook, key, etc.)
     */
    public function startStream(): array
    {
        return $this->request('StartStream');
    }

    /**
     * Detiene streaming
     */
    public function stopStream(): array
    {
        return $this->request('StopStream');
    }

    /**
     * Devuelve el estado de stream.
     * En v5 suele devolver outputActive, outputState, etc.
     */
    public function getStreamStatus(): array
    {
        return $this->request('GetStreamStatus');
    }

    /**
     * True si está emitiendo ahora mismo.
     */
    public function isStreaming(): bool
    {
        $res = $this->getStreamStatus();
        // v5: outputActive (boolean)
        return (bool)($res['outputActive'] ?? false);
    }

    // =========================
    // Core RPC
    // =========================

    /**
     * Envía un Request (op=6) y espera RequestResponse (op=7) con el mismo requestId.
     * Devuelve responseData si OK.
     */
    public function request(string $requestType, array $requestData = []): array
    {
        $this->connect();
        if (!$this->identified) {
            throw new RuntimeException('OBS WS: no identificado');
        }

        $requestId = bin2hex(random_bytes(8));

        $payload = [
            'op' => 6,
            'd' => [
                'requestType' => $requestType,
                'requestId'   => $requestId,
                'requestData' => (object)$requestData,
            ],
        ];

        $this->sendJson($payload);

        // Esperamos hasta recibir la respuesta de ese requestId
        $deadline = time() + 5;
        while (time() <= $deadline) {
            $msg = $this->recvJson();

            // Nos interesa op=7 (RequestResponse)
            if (($msg['op'] ?? null) !== 7) {
                // pueden llegar otros mensajes/eventos; los ignoramos aquí
                continue;
            }

            $d = $msg['d'] ?? [];
            if (($d['requestId'] ?? '') !== $requestId) {
                continue;
            }

            $status = $d['requestStatus'] ?? [];
            $ok = (bool)($status['result'] ?? false);

            if (!$ok) {
                $code = $status['code'] ?? 'ERR';
                $comment = $status['comment'] ?? 'Sin detalle';
                throw new RuntimeException("OBS WS Request {$requestType} falló: {$code} - {$comment}");
            }

            $responseData = $d['responseData'] ?? [];
            return is_array($responseData) ? $responseData : [];
        }

        throw new RuntimeException("OBS WS: timeout esperando respuesta para {$requestType}");
    }

    // =========================
    // Helpers
    // =========================

    private function sendJson(array $payload): void
    {
        if (!$this->ws) throw new RuntimeException('OBS WS: conexión no iniciada');
        $this->ws->send(json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    private function recvJson(): array
    {
        if (!$this->ws) throw new RuntimeException('OBS WS: conexión no iniciada');
        $raw = $this->ws->receive();
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('OBS WS: mensaje JSON inválido');
        }
        return $data;
    }

    /**
     * Auth OBS WS v5:
     *  secret = base64( sha256( password + salt ) )
     *  auth   = base64( sha256( secret + challenge ) )
     */
    private function computeAuth(string $password, string $salt, string $challenge): string
    {
        $secret = base64_encode(hash('sha256', $password . $salt, true));
        $auth = base64_encode(hash('sha256', $secret . $challenge, true));
        return $auth;
    }
}
