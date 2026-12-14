<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\RateLimiter;
use ManejadorErrores;

/**
 * Controlador POO que recibe errores del navegador (`error_logger.js`),
 * valida origen/tamaño/JSON y los registra en `storage/logs/error_log.md`.
 *
 * Atiende el endpoint `controllers/clientErrorController.php`. No requiere sesión activa para poder
 * capturar fallos en páginas públicas o de autenticación, protegiéndose mediante validación de mismo origen.
 */
class ClientErrorController extends Controller
{
    /**
     * Límite máximo permitido en bytes para el cuerpo JSON recibido.
     *
     * @var int
     */
    public const MAX_BYTES = 8192;

    /**
     * Máximo de reportes de error permitidos por IP dentro de la ventana temporal.
     *
     * @var int
     */
    public const MAX_REQUESTS_PER_WINDOW = 30;

    /**
     * Ventana de tiempo del limitador de tasa en segundos (1 minuto).
     *
     * @var int
     */
    public const RATE_WINDOW_SECONDS = 60;

    /**
     * Limitador de tasa para evitar inundación y rotación abusiva del archivo de logs.
     *
     * @var RateLimiter
     */
    private RateLimiter $rateLimiter;

    /**
     * Inicializa el controlador con un limitador de tasa opcional.
     *
     * @param RateLimiter|null $rateLimiter Limitador de tasa inyectable para pruebas.
     */
    public function __construct(?RateLimiter $rateLimiter = null)
    {
        $this->rateLimiter = $rateLimiter ?? new RateLimiter();
    }

    /**
     * Procesa la petición HTTP actual de reporte de error del cliente y responde en JSON.
     *
     * Ruta/Acción: `POST controllers/clientErrorController.php`.
     * Validaciones: delega en {@see process()} la verificación de método POST, mismo origen,
     * límite de tamaño (`MAX_BYTES` + 1 leído de `php://input`) y estructura JSON.
     * Responsabilidades: lee el cuerpo crudo, registra el evento y emite respuesta JSON limpia.
     *
     * @return never
     */
    public function handle(): never
    {
        $rawBody = file_get_contents('php://input', false, null, 0, self::MAX_BYTES + 1);
        $result  = $this->process(
            method: (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
            origin: (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''),
            host: (string) ($_SERVER['HTTP_HOST'] ?? ''),
            rawBody: $rawBody !== false ? $rawBody : null,
            clientIp: (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
        );

        $this->respondJsonClean($result['status'], $result['payload']);
    }

    /**
     * Valida la petición y registra el error de cliente devolviendo estado HTTP y payload.
     *
     * Ruta/Acción: núcleo de validación de `POST controllers/clientErrorController.php`.
     * Validaciones:
     * - Método HTTP estrictamente `POST` (405 en caso contrario).
     * - Origen (`HTTP_ORIGIN` o `HTTP_REFERER`) coincidente con `HTTP_HOST` mediante {@see isAllowedOrigin()} (403).
     * - Límite de tasa por IP (429 si excede `MAX_REQUESTS_PER_WINDOW` por minuto).
     * - Cuerpo no nulo, no vacío y con longitud menor o igual a {@see MAX_BYTES} (400).
     * - Payload JSON decodificable como arreglo asociativo (400).
     * - Recorte de longitud multibyte de campos y extracción exclusiva del path de `pagina` para omitir tokens en query string.
     *
     * @param string  $method   Método HTTP recibido.
     * @param ?string $origin   Cabecera `Origin` o `Referer` enviada por el cliente.
     * @param ?string $host     Cabecera `Host` del servidor.
     * @param ?string $rawBody  Cuerpo crudo de la petición.
     * @param string  $clientIp Dirección IP del cliente para limitar tasa.
     * @return array{status: int, payload: array<string, mixed>} Código HTTP resultante y respuesta JSON.
     */
    public function process(
        string $method,
        ?string $origin,
        ?string $host,
        ?string $rawBody,
        string $clientIp = 'unknown'
    ): array {
        if (strtoupper($method) !== 'POST') {
            return ['status' => 405, 'payload' => ['ok' => false, 'error' => 'metodo_no_permitido']];
        }

        if (!$this->isAllowedOrigin($origin, $host)) {
            return ['status' => 403, 'payload' => ['ok' => false, 'error' => 'origen_no_permitido']];
        }

        if (!$this->rateLimiter->attempt('client_error|' . $clientIp, self::MAX_REQUESTS_PER_WINDOW, self::RATE_WINDOW_SECONDS)) {
            return ['status' => 429, 'payload' => ['ok' => false, 'error' => 'demasiadas_peticiones']];
        }

        if ($rawBody === null || $rawBody === '' || strlen($rawBody) > self::MAX_BYTES) {
            return ['status' => 400, 'payload' => ['ok' => false, 'error' => 'cuerpo_invalido']];
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return ['status' => 400, 'payload' => ['ok' => false, 'error' => 'json_invalido']];
        }

        $text = static fn (string $key, int $max): string => mb_substr(
            trim((string) ($data[$key] ?? '')),
            0,
            $max,
            'UTF-8'
        );

        // Solo la ruta de la página: la query string puede contener tokens sensibles.
        $page = (string) parse_url($text('pagina', 500), PHP_URL_PATH);
        $type = $text('tipo', 80);

        $reference = ManejadorErrores::registrarCliente(
            $type !== '' ? $type : 'Error',
            $text('mensaje', 600),
            $text('archivo', 300),
            max(0, (int) ($data['linea'] ?? 0)),
            max(0, (int) ($data['columna'] ?? 0)),
            $text('traza', 3000),
            $page
        );

        return ['status' => 200, 'payload' => ['ok' => true, 'referencia' => $reference]];
    }

    /**
     * Verifica que el origen de la petición coincida con el host actual del sitio.
     *
     * @param ?string $origin URL de origen o referencia enviada en la cabecera HTTP.
     * @param ?string $host   Host esperado de la aplicación.
     * @return bool `true` si ambos hosts son válidos y coinciden sin distinción de mayúsculas; `false` en caso contrario.
     */
    public function isAllowedOrigin(?string $origin, ?string $host): bool
    {
        if ($origin === null || $origin === '') {
            return false;
        }

        $originHost = (string) parse_url($origin, PHP_URL_HOST);
        $siteHost   = (string) parse_url('//' . ($host ?? ''), PHP_URL_HOST);

        return $originHost !== '' && strcasecmp($originHost, $siteHost) === 0;
    }

    /**
     * Descarta salidas previas en búfer y envía la respuesta JSON con cabeceras seguras.
     *
     * @param int                  $statusCode Código de estado HTTP a emitir.
     * @param array<string, mixed> $payload    Estructura serializable a JSON.
     * @return never
     */
    private function respondJsonClean(int $statusCode, array $payload): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
