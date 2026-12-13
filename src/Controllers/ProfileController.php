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

    private ProfileModel $profileModel;
    private DocumentService $documentService;

    public function __construct(
        ?ProfileModel $profileModel = null,
        ?DocumentService $documentService = null
    ) {
        $this->profileModel    = $profileModel ?? new ProfileModel();
        $this->documentService = $documentService ?? new DocumentService();
    }

    /**
     * Procesa la petición actual (POST de acciones o GET de vista) y devuelve los datos
     * necesarios cuando es incluido por views/users/profile.php.
     *
     * @return array{
     *     usuario: array<string, mixed>,
     *     csrf: string,
     *     documentos: array<string, array<int, array<string, mixed>>>,
     *     totalDocs: int,
     *     docsListos: int
     * }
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
     * Procesa las acciones POST del perfil (actualizar datos/contraseña o eliminar cuenta).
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
     * Elimina la cuenta completa (sp_eliminar_usuario) y cierra la sesión de forma segura.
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
     * Carga los datos de perfil, token CSRF y documentos para views/users/profile.php.
     *
     * @return array{
     *     usuario: array<string, mixed>,
     *     csrf: string,
     *     documentos: array<string, array<int, array<string, mixed>>>,
     *     totalDocs: int,
     *     docsListos: int
     * }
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
     * @param array<string, mixed> $payload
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

    private function isAjaxRequest(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    private function postString(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    private function isDuplicateEmailException(Throwable $e): bool
    {
        if (!$e instanceof PDOException) {
            return false;
        }

        $driverCode = $e->errorInfo[1] ?? null;

        return (int) $driverCode === 1062 || (string) $e->getCode() === '23000';
    }
}
