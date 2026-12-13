<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\DocumentService;

/**
 * Controlador POO para visualizar y descargar manuales y anexos solo con sesión activa.
 *
 * Atiende el adaptador `controllers/documentsController.php`.
 */
class DocumentController extends Controller
{
    /**
     * Servicio de resolución de catálogo documental, rutas seguras y rangos HTTP.
     *
     * @var DocumentService
     */
    private DocumentService $documentService;

    /**
     * Inicializa el controlador con el servicio de documentos.
     *
     * @param ?DocumentService $documentService Servicio documental (opcional, se instancia por defecto).
     */
    public function __construct(?DocumentService $documentService = null)
    {
        $this->documentService = $documentService ?? new DocumentService();
    }

    /**
     * Atiende solicitudes de visualización o descarga de documentos del catálogo.
     *
     * Ruta/Acción: `GET controllers/documentsController.php?doc={clave}&modo=ver|descargar`.
     * Validaciones: exige sesión autenticada ({@see Auth::requireAuth()}), normaliza `doc` y `modo`
     * (desde parámetros o `$_GET`) y valida la existencia y disponibilidad física del documento
     * mediante {@see DocumentService::resolveDelivery()} (responde HTTP 404 si no existe).
     * Responsabilidades: renderiza el visor Markdown (`docs/viewer`) cuando `action === 'viewer'` o
     * transmite el archivo binario/texto al cliente mediante {@see streamDocument()}.
     *
     * @param ?string $key  Clave identificadora del documento en el catálogo (opcional; fallback a `$_GET['doc']`).
     * @param ?string $mode Modo de entrega (`ver` o `descargar`; fallback a `$_GET['modo']` o `'ver'`).
     * @return never
     *
     * @throws \RuntimeException Si la vista `docs/viewer` no se encuentra al renderizar documentos Markdown.
     */
    public function handle(?string $key = null, ?string $mode = null): never
    {
        Auth::requireAuth();

        $docKey  = $key ?? (is_string($_GET['doc'] ?? null) ? $_GET['doc'] : '');
        $docMode = $mode ?? (is_string($_GET['modo'] ?? null) ? $_GET['modo'] : 'ver');

        $delivery = $this->documentService->resolveDelivery($docKey, $docMode);

        if ($delivery === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Documento no disponible.';
            exit;
        }

        if ($delivery['action'] === 'viewer') {
            header('Content-Type: text/html; charset=utf-8');
            $this->render('docs/viewer', [
                'claveDoc'     => $delivery['claveDoc'],
                'descargaAuto' => $delivery['descargaAuto'],
                'tituloDoc'    => $delivery['tituloDoc'],
                'contenidoMd'  => $delivery['contenidoMd'],
            ]);
            exit;
        }

        $this->streamDocument($delivery);
    }

    /**
     * Envía el archivo al navegador (`inline` para PDF/SQL/MP4 en modo `ver`, o `attachment` para descarga).
     *
     * Validaciones: para archivos MP4 valida la cabecera `HTTP_RANGE` con
     * {@see DocumentService::parseByteRange()} y emite estado `416` si el rango es inválido o `206` si es parcial.
     * Responsabilidades: limpia búferes previos, establece cabeceras `Content-Type`, `Content-Disposition`,
     * `X-Content-Type-Options: nosniff` y `Content-Length`, libera el bloqueo de sesión en videos y transmite por bloques.
     *
     * @param array<string, mixed> $delivery Metadatos resueltos del archivo a transmitir (`mimeType`, `disposition`,
     *                                       `archivo`, `size`, `extension`, `ruta`).
     * @return never
     */
    private function streamDocument(array $delivery): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: ' . $delivery['mimeType']);
        header('Content-Disposition: ' . $delivery['disposition'] . '; filename="' . $delivery['archivo'] . '"');
        header('X-Content-Type-Options: nosniff');

        $totalSize = (int) $delivery['size'];
        $start     = 0;
        $end       = max(0, $totalSize - 1);

        if ($delivery['extension'] === 'mp4') {
            header('Accept-Ranges: bytes');

            $range = $this->documentService->parseByteRange(
                is_string($_SERVER['HTTP_RANGE'] ?? null) ? $_SERVER['HTTP_RANGE'] : null,
                $totalSize
            );

            if (!$range['valid']) {
                http_response_code(416);
                header('Content-Range: bytes */' . $totalSize);
                exit;
            }

            $start = $range['start'];
            $end   = $range['end'];

            if (isset($_SERVER['HTTP_RANGE']) && $totalSize > 0 && ($start > 0 || $end < $totalSize - 1)) {
                http_response_code(206);
                header('Content-Range: bytes ' . $start . '-' . $end . '/' . $totalSize);
            }

            // Liberar la sesión para que un video largo no bloquee otras peticiones del usuario.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            set_time_limit(0);
        }

        $length = $totalSize > 0 ? ($end - $start + 1) : 0;
        header('Content-Length: ' . $length);

        $handle = fopen((string) $delivery['ruta'], 'rb');
        if ($handle !== false) {
            fseek($handle, $start);
            $remaining = $length;

            while ($remaining > 0 && !feof($handle) && !connection_aborted()) {
                $chunk = fread($handle, min(8192 * 16, $remaining));
                if ($chunk === false) {
                    break;
                }
                echo $chunk;
                $remaining -= strlen($chunk);
                flush();
            }

            fclose($handle);
        }

        exit;
    }
}
