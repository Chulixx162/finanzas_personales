<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Session;
use App\Models\ProfileModel;
use App\Services\AuthService;
use App\Services\DocumentService;
use PDOException;
use Throwable;

/**
 * Controlador POO del perfil de usuario: edición, cambio de contraseña,
 * eliminación de cuenta y listado de documentos de soporte.
 *
 * Atiende el adaptador `controllers/profileController.php` y la vista `views/users/profile.php`.
 */
class ProfileController extends Controller
{
    /**
     * Código HTTP asociado a cada error funcional en respuestas JSON/AJAX.
     *
     * @var array<string, int>
     */
    private const ERROR_STATUS_MAP = [
        'datos'         => 422,
        'correo'        => 409,
        'contrasena'    => 403,
        'csrf'          => 403,
        'sesion'        => 401,
        'actualizacion' => 500,
        'eliminacion'   => 500,
    ];

    /**
     * Modelo de acceso a datos de perfil y credenciales del usuario.
     *
     * @var ProfileModel
     */
    private ProfileModel $profileModel;

    /**
     * Servicio de catálogo documental para mostrar manuales y anexos en el perfil.
     *
     * @var DocumentService
     */
    private DocumentService $documentService;

    /**
     * Inicializa el controlador con el modelo de perfil y el servicio documental.
     *
     * @param ?ProfileModel    $profileModel    Modelo de perfil (opcional, se instancia por defecto).
     * @param ?DocumentService $documentService Servicio de documentos (opcional, se instancia por defecto).
     */
    public function __construct(
        ?ProfileModel $profileModel = null,
        ?DocumentService $documentService = null
    ) {
        $this->profileModel    = $profileModel ?? new ProfileModel();
        $this->documentService = $documentService ?? new DocumentService();
    }

    /**
     * Procesa la petición actual (POST de acciones o GET de vista) y devuelve los datos
     * necesarios cuando es incluido por `views/users/profile.php`.
     *
     * Ruta/Acción: `GET|POST controllers/profileController.php` o inclusión directa desde `views/users/profile.php`.
     * Validaciones: exige sesión autenticada mediante {@see ensureAuthenticatedSession()}; si la petición
     * es POST delega en {@see handlePost()}, y si es acceso directo por GET redirige a la vista del perfil.
     *
     * @param bool $isDirectAccess Indica si la petición llegó directamente al controlador en lugar de ser incluida por la vista.
     * @return array{
     *     usuario: array<string, mixed>,
     *     csrf: string,
     *     documentos: array<string, array<int, array<string, mixed>>>,
     *     totalDocs: int,
     *     docsListos: int
     * } Datos del usuario, token CSRF y resumen documental para renderizar el perfil.
     */
    public function handleRequest(bool $isDirectAccess = false): array
    {
        $userId = $this->ensureAuthenticatedSession();

        if ($this->isPost()) {
            $this->handlePost($userId);
        }

        if ($isDirectAccess) {
            $this->redirect('views/users/profile.php');
        }

        return $this->loadProfileViewData($userId);
    }

    /**
     * Procesa las acciones POST del perfil (`actualizar` datos/contraseña o `eliminar` cuenta).
     *
     * Ruta/Acción: `POST controllers/profileController.php` con campo `accion=actualizar|eliminar`.
     * Validaciones:
     * - Verifica token CSRF mediante {@see verifyCsrf()} (error `'csrf'`, HTTP 403).
     * - Verifica existencia del usuario en BD mediante {@see ProfileModel::getCredentials()} (cierra sesión si no existe).
     * - Valida `contrasena_actual` con `password_verify()` (error `'contrasena'`, HTTP 403).
     * Responsabilidades: despacha hacia {@see updateProfile()} o {@see deleteAccount()} y captura excepciones
     * SQL de correo duplicado o fallos de persistencia.
     *
     * @param int $userId ID del usuario autenticado en sesión.
     * @return never
     */
    public function handlePost(int $userId): never
    {
        $action = $this->postString('accion');

        if (!$this->verifyCsrf()) {
            $this->fail('csrf');
        }

        try {
            $credentials = $this->profileModel->getCredentials($userId);

            if (!$credentials) {
                Auth::logout();

                if ($this->isAjaxRequest()) {
                    $this->respondJsonClean(['ok' => false, 'error' => 'sesion'], 401);
                }

                $this->redirect('views/auth/login.php');
            }

            $currentPassword = $this->postString('contrasena_actual');

            if (
                $currentPassword === '' ||
                !password_verify($currentPassword, (string) ($credentials['contrasena'] ?? ''))
            ) {
                $this->fail('contrasena');
            }

            if ($action === 'actualizar') {
                $this->updateProfile($userId);
            }

            if ($action === 'eliminar') {
                $this->deleteAccount($userId);
            }

            $this->fail('datos');
        } catch (Throwable $e) {
            error_log('ProfileController: ' . $e->getMessage());

            if ($this->isDuplicateEmailException($e)) {
                $this->fail('correo');
            }

            $this->fail($action === 'eliminar' ? 'eliminacion' : 'actualizacion');
        }
    }

    /**
     * Valida la sesión activa, registra actividad y envía cabeceras privadas.
     *
     * Validaciones: inicia sesión, verifica {@see Auth::check()} (devolviendo JSON 401 en AJAX o redirigiendo
     * con {@see Auth::requireAuth()} en navegación normal), actualiza marca de actividad y cabeceras sin caché.
     *
     * @return int ID del usuario autenticado.
     */
    private function ensureAuthenticatedSession(): int
    {
        Session::start();

        if (!Auth::check()) {
            Auth::restoreRememberedSession();
        }

        if (!Auth::check()) {
            if ($this->isAjaxRequest()) {
                $this->respondJsonClean(['ok' => false, 'error' => 'sesion'], 401);
            }

            return Auth::requireAuth();
        }

        $userId = (int) Auth::id();
        Session::touchActivity();
        Session::sendPrivateHeaders();

        return $userId;
    }

    /**
     * Actualiza el nombre y opcionalmente la contraseña del usuario autenticado.
     *
     * Ruta/Acción: `POST controllers/profileController.php` (`accion=actualizar`).
     * Validaciones: comprueba que `nombre` tenga entre 2 y 50 caracteres UTF-8 y que `contrasena_nueva`,
     * si se proporciona, tenga al menos 8 caracteres; conserva el correo almacenado sin permitir alterarlo.
     * Responsabilidades: persiste cambios vía {@see ProfileModel::updateProfile()}, actualiza datos en sesión,
     * regenera el ID de sesión si cambió la contraseña y responde JSON (AJAX) o redirige.
     *
     * @param int $userId ID del usuario autenticado.
     * @return never
     */
    private function updateProfile(int $userId): never
    {
        $nombre      = trim($this->postString('nombre'));
        $newPassword = $this->postString('contrasena_nueva');

        $stored = $this->profileModel->findById($userId);
        if (!$stored) {
            $this->fail('actualizacion');
        }

        // El correo no se modifica desde este formulario; se conserva el almacenado.
        $correo = (string) ($stored['correo'] ?? '');

        if (
            mb_strlen($nombre, 'UTF-8') < 2 ||
            mb_strlen($nombre, 'UTF-8') > 50 ||
            ($newPassword !== '' && strlen($newPassword) < 8)
        ) {
            $this->fail('datos');
        }

        if (!$this->profileModel->updateProfile($userId, $nombre, $correo, $newPassword)) {
            $this->fail('actualizacion');
        }

        Session::set('user_nombre', $nombre);
        Session::set('user_email', $correo);

        if ($newPassword !== '') {
            Session::regenerate(true);
        }

        if ($this->isAjaxRequest()) {
            $this->respondJsonClean([
                'ok'     => true,
                'nombre' => $nombre,
                'correo' => $correo,
            ]);
        }

        $this->redirect('views/users/profile.php', ['mensaje' => 'actualizado']);
    }

    /**
     * Elimina la cuenta completa (`sp_eliminar_usuario`) y cierra la sesión de forma segura.
     *
     * Ruta/Acción: `POST controllers/profileController.php` (`accion=eliminar`).
     * Validaciones: exige confirmación explícita (`confirmar_eliminacion === 'si'`).
     * Responsabilidades: ejecuta {@see ProfileModel::deleteAccount()}, destruye la sesión con {@see Auth::logout()}
     * y responde JSON (AJAX) o redirige al formulario de acceso.
     *
     * @param int $userId ID del usuario autenticado.
     * @return never
     */
    private function deleteAccount(int $userId): never
    {
        if ($this->postString('confirmar_eliminacion') !== 'si') {
            $this->fail('datos');
        }

        if (!$this->profileModel->deleteAccount($userId)) {
            $this->fail('eliminacion');
        }

        try {
            (new AuthService())->forgetRememberCookie();
        } catch (Throwable $e) {
            // No bloquear el cierre de sesión si falla la limpieza de la cookie auxiliar.
        }

        Auth::logout();

        if ($this->isAjaxRequest()) {
            $this->respondJsonClean([
                'ok'       => true,
                'redirect' => 'views/auth/login.php',
            ]);
        }

        $this->redirect('views/auth/login.php');
    }

    /**
     * Carga los datos de perfil, token CSRF y documentos para `views/users/profile.php`.
     *
     * Validaciones: verifica que el usuario exista en base de datos; si fue eliminado externamente, cierra sesión
     * y redirige a `views/auth/login.php?error=sesion`.
     *
     * @param int $userId ID del usuario autenticado.
     * @return array{
     *     usuario: array<string, mixed>,
     *     csrf: string,
     *     documentos: array<string, array<int, array<string, mixed>>>,
     *     totalDocs: int,
     *     docsListos: int
     * } Datos listos para la vista de perfil.
     */
    private function loadProfileViewData(int $userId): array
    {
        $usuario = $this->profileModel->findById($userId);

        if (!$usuario) {
            Auth::logout();
            $this->redirect('views/auth/login.php', ['error' => 'sesion']);
        }

        Session::set('user_nombre', (string) ($usuario['nombre'] ?? ''));
        Session::set('user_email', (string) ($usuario['correo'] ?? ''));

        $docsSummary = $this->documentService->listForProfile();

        return [
            'usuario'    => $usuario,
            'csrf'       => Csrf::token(),
            'documentos' => $docsSummary['groups'],
            'totalDocs'  => $docsSummary['total'],
            'docsListos' => $docsSummary['available'],
        ];
    }

    /**
     * Responde un error en formato JSON (AJAX) o mediante redirección tradicional.
     *
     * @param string $code Código funcional de error (clave de {@see ERROR_STATUS_MAP}).
     * @return never
     */
    private function fail(string $code): never
    {
        if ($this->isAjaxRequest()) {
            $this->respondJsonClean(
                ['ok' => false, 'error' => $code],
                self::ERROR_STATUS_MAP[$code] ?? 400
            );
        }

        $this->redirect('views/users/profile.php', ['error' => $code]);
    }

    /**
     * Descarta salidas previas en búfer y envía una respuesta JSON limpia.
     *
     * @param array<string, mixed> $payload    Estructura de respuesta serializable a JSON.
     * @param int                  $statusCode Código de estado HTTP.
     * @return never
     */
    private function respondJsonClean(array $payload, int $statusCode = 200): never
    {
        $leftover = '';
        while (ob_get_level() > 0) {
            $leftover .= (string) ob_get_clean();
        }

        if (trim($leftover) !== '') {
            error_log('ProfileController: salida inesperada antes del JSON: ' . $leftover);
        }

        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Determina si la petición HTTP actual fue realizada mediante AJAX (`XMLHttpRequest`).
     *
     * @return bool `true` si la cabecera `X-Requested-With` es `XMLHttpRequest`.
     */
    private function isAjaxRequest(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    /**
     * Lee de forma segura un parámetro de cadena desde `$_POST`.
     *
     * @param string $key Nombre del campo POST.
     * @return string Valor del campo o cadena vacía si no existe o no es string.
     */
    private function postString(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * Comprueba si una excepción corresponde a una violación de unicidad en base de datos (MySQL 1062 / SQLSTATE 23000).
     *
     * @param Throwable $e Excepción capturada durante la persistencia.
     * @return bool `true` si se trata de un error por clave única duplicada.
     */
    private function isDuplicateEmailException(Throwable $e): bool
    {
        if (!$e instanceof PDOException) {
            return false;
        }

        $driverCode = $e->errorInfo[1] ?? null;

        return (int) $driverCode === 1062 || (string) $e->getCode() === '23000';
    }
}
