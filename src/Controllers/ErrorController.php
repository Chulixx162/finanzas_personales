<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

/**
 * Controlador POO de páginas de error HTTP (HTML amigable o JSON para AJAX/fetch).
 *
 * Atiende el adaptador `controllers/errorController.php` y es invocado por el manejador global de errores.
 */
class ErrorController extends Controller
{
    /**
     * Códigos HTTP soportados con su título y mensaje amigable.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    public const HTTP_ERRORS = [
        400 => ['Solicitud no válida', 'No pudimos entender lo que pediste. Revisa el enlace e inténtalo de nuevo.'],
        403 => ['Acceso denegado', 'No tienes permiso para ver esta página.'],
        404 => ['Página no encontrada', 'La página que buscas no existe o fue movida.'],
        405 => ['Acción no permitida', 'Esta acción no está permitida desde aquí.'],
        500 => ['Algo salió mal', 'Tuvimos un problema de nuestro lado. Ya quedó registrado y lo vamos a revisar. Tus datos están a salvo.'],
        503 => ['Servicio no disponible', 'Estamos haciendo ajustes. Inténtalo de nuevo en unos minutos.'],
    ];

    /**
     * Determina si el cliente espera una respuesta JSON en lugar de HTML.
     *
     * Validaciones: evalúa la cabecera `HTTP_X_REQUESTED_WITH` (`xmlhttprequest`),
     * las cabeceras de respuesta ya emitidas (`content-type: application/json`) y la cabecera `HTTP_ACCEPT`.
     *
     * @return bool `true` si la petición corresponde a AJAX/JSON; `false` si debe responderse HTML.
     */
    public function expectsJson(): bool
    {
        if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            return true;
        }

        foreach (headers_list() as $header) {
            if (stripos($header, 'content-type: application/json') === 0) {
                return true;
            }
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));

        return str_contains($accept, 'application/json') && !str_contains($accept, 'text/html');
    }

    /**
     * Limpia los búferes de salida y responde la vista amigable o JSON según la petición.
     *
     * Ruta/Acción: respuesta ante errores HTTP (400, 403, 404, 405, 500, 503).
     * Validaciones: normaliza `$code` contra {@see HTTP_ERRORS} (fallback a 500) y expone `$detail`
     * únicamente cuando `app_debug()` está habilitado.
     * Responsabilidades: descarta salida previa en búferes, envía cabeceras anti-caché y `nosniff`,
     * responde JSON si {@see expectsJson()} es verdadero o renderiza `errors/error` en HTML.
     *
     * @param int     $code      Código de estado HTTP del error.
     * @param string  $reference Código de referencia del incidente registrado en bitácora (opcional).
     * @param ?string $detail    Detalle técnico del error (solo visible en modo depuración).
     * @return void
     *
     * @throws \RuntimeException Si la vista `errors/error` no existe al renderizar en HTML.
     */
    public function show(int $code = 500, string $reference = '', ?string $detail = null): void
    {
        if (!isset(self::HTTP_ERRORS[$code])) {
            $code = 500;
        }

        [$titulo, $mensaje] = self::HTTP_ERRORS[$code];
        $esJson             = $this->expectsJson();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            http_response_code($code);
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Content-Type-Options: nosniff');
        }

        $detalle = (function_exists('app_debug') && app_debug()) ? $detail : null;

        if ($esJson) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }

            echo json_encode([
                'ok'         => false,
                'error'      => 'error_interno',
                'mensaje'    => $mensaje,
                'referencia' => $reference !== '' ? $reference : null,
            ], JSON_UNESCAPED_UNICODE);

            return;
        }

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }

        $base     = function_exists('app_base') ? app_base() : '/';
        $logueado = session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_id']);
        $destino  = $base . ($logueado ? 'views/users/dashboard.php' : 'public/index.php');

        $this->render('errors/error', [
            'codigo'     => $code,
            'titulo'     => $titulo,
            'mensaje'    => $mensaje,
            'referencia' => $reference,
            'detalle'    => $detalle,
            'base'       => $base,
            'destino'    => $destino,
        ]);
    }

    /**
     * Atiende la apertura directa del controlador mediante `?code=404`.
     *
     * Ruta/Acción: `GET controllers/errorController.php?code={codigo}`.
     * Validaciones: filtra `$_GET['code']` como entero con `FILTER_VALIDATE_INT` y valida su presencia
     * en {@see HTTP_ERRORS}, utilizando `404` como valor por defecto ante códigos inválidos o no soportados.
     *
     * @return void
     *
     * @throws \RuntimeException Si la vista `errors/error` no existe al delegar en {@see show()}.
     */
    public function showFromRequest(): void
    {
        $code = filter_input(INPUT_GET, 'code', FILTER_VALIDATE_INT);

        if (!$code || !isset(self::HTTP_ERRORS[$code])) {
            $code = 404;
        }

        $this->show($code);
    }
}
