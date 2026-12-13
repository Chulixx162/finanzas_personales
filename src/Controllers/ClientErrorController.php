<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use ManejadorErrores;

/**
 * Controlador POO que recibe errores del navegador (error_logger.js),
 * valida origen/tamaño/JSON y los registra en storage/logs/error_log.md.
 */
class ClientErrorController extends Controller
{
    public const MAX_BYTES = 8192;

    /**
     * Procesa la petición HTTP actual y responde en JSON.
     */
    public function handle(): never
    {
        $rawBody = file_get_contents('php://input', false, null, 0, self::MAX_BYTES + 1);
        $result  = $this->process(
            method: (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
            origin: (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''),
            host: (string) ($_SERVER['HTTP_HOST'] ?? ''),
            rawBody: $rawBody !== false ? $rawBody : null
        );

        $this->respondJsonClean($result['status'], $result['payload']);
    }

    /**
     * Valida la petición y registra el error de cliente devolviendo estado HTTP y payload.
     *
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function process(string $method, ?string $origin, ?string $host, ?string $rawBody): array
    {
        if (strtoupper($method) !== 'POST') {
            return ['status' => 405, 'payload' => ['ok' => false, 'error' => 'metodo_no_permitido']];
        }

        if (!$this->isAllowedOrigin($origin, $host)) {
            return ['status' => 403, 'payload' => ['ok' => false, 'error' => 'origen_no_permitido']];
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
     * @param array<string, mixed> $payload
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
