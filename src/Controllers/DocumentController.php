<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\DocumentService;

/**
 * Controlador POO para visualizar y descargar manuales y anexos solo con sesión activa.
 */
class DocumentController extends Controller
{
    private DocumentService $documentService;

    public function __construct(?DocumentService $documentService = null)
    {
        $this->documentService = $documentService ?? new DocumentService();
    }

    /**
     * Atiende solicitudes de visualización o descarga de documentos del catálogo.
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
     * Envía el archivo al navegador (inline para PDF/SQL/MP4 en modo ver, o attachment para descarga).
     *
     * @param array<string, mixed> $delivery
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
