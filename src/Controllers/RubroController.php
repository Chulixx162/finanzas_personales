<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Services\RubroService;

/**
 * Controlador POO para CRUD de rubros y control de cupo presupuestal.
 *
 * Atiende el adaptador `controllers/rubrosController.php` y las vistas en `views/rubros/`.
 */
class RubroController
{
    /**
     * Servicio de negocio para rubros, cálculo de cupo disponible y validaciones.
     *
     * @var RubroService
     */
    private RubroService $service;

    /**
     * Inicializa el controlador con el servicio de rubros.
     *
     * @param ?RubroService $service Servicio de rubros (opcional, se instancia por defecto).
     */
    public function __construct(?RubroService $service = null)
    {
        $this->service = $service ?? new RubroService();
    }

    /**
     * Despacha la acción solicitada (`store`, `update`, `delete`, `create`, `edit` o `index`).
     *
     * Ruta/Acción: `GET|POST controllers/rubrosController.php?action=index|create|store|edit|update|delete`.
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}), requiere método HTTP POST
     * para ejecutar `store` y `update` y delega en {@see RubroService} la validación de montos, cupo presupuestal
     * disponible, pertenencia de categoría/rubro y sanitización de entradas.
     * Responsabilidades: ejecuta mutaciones con redirección o prepara listados, estado de cupo y datos de formulario.
     *
     * @param array<string, mixed> $query     Parámetros GET (`action`, `id`).
     * @param array<string, mixed> $post      Datos POST del formulario de creación o edición de rubro.
     * @param string               $method    Método HTTP de la petición.
     * @param ?int                 $userId    ID del usuario autenticado (opcional).
     * @param bool                 $terminate Indica si debe ejecutar redirección y finalizar en acciones con redirect.
     * @return array{
     *     action: string,
     *     rubros: array<int, array<string, mixed>>,
     *     estadoCupo: array<string, mixed>,
     *     categorias: array<int, array<string, mixed>>,
     *     rubroEdit: ?array<string, mixed>,
     *     cupoJson: string,
     *     redirect: ?string
     * } Datos preparados para la vista y ruta de redirección cuando corresponda.
     *
     * @throws \RuntimeException Si falla la autenticación con callback personalizado o la consulta de base de datos.
     */
    public function handle(
        array $query = [],
        array $post = [],
        string $method = 'GET',
        ?int $userId = null,
        bool $terminate = true
    ): array {
        $resolvedUserId = $userId ?? Auth::requireAuth();
        $action         = is_string($query['action'] ?? null) ? $query['action'] : 'index';
        $httpMethod     = strtoupper($method);

        $rubros     = [];
        $estadoCupo = [];
        $categorias = [];
        $rubroEdit  = null;
        $cupoJson   = '';
        $redirect   = null;

        $csrfToken   = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;
        $csrfError   = 'views/rubros/index.php?error=' . urlencode('La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.');

        switch ($action) {
            case 'store':
                if ($httpMethod !== 'POST') {
                    $redirect = 'views/rubros/index.php';
                    break;
                }

                if (!Csrf::validate($csrfToken)) {
                    $redirect = $csrfError;
                    break;
                }

                $result   = $this->service->store($resolvedUserId, $post);
                $redirect = $result['redirect'];
                break;

            case 'update':
                if ($httpMethod !== 'POST') {
                    $redirect = 'views/rubros/index.php';
                    break;
                }

                if (!Csrf::validate($csrfToken)) {
                    $redirect = $csrfError;
                    break;
                }

                $result   = $this->service->update($resolvedUserId, $post);
                $redirect = $result['redirect'];
                break;

            case 'delete':
                if ($httpMethod !== 'POST') {
                    $redirect = 'views/rubros/index.php';
                    break;
                }

                if (!Csrf::validate($csrfToken)) {
                    $redirect = $csrfError;
                    break;
                }

                $result   = $this->service->delete($resolvedUserId, $post['id'] ?? $query['id'] ?? null);
                $redirect = $result['redirect'];
                break;

            case 'create':
                $data       = $this->service->prepareCreate($resolvedUserId);
                $categorias = $data['categorias'];
                $cupoJson   = $data['cupoJson'];
                $redirect   = $data['redirect'];
                break;

            case 'edit':
                $data       = $this->service->prepareEdit($resolvedUserId, $query['id'] ?? null);
                $categorias = $data['categorias'];
                $rubroEdit  = $data['rubroEdit'];
                $cupoJson   = $data['cupoJson'];
                break;

            default:
                $data       = $this->service->listWithQuota($resolvedUserId);
                $rubros     = $data['rubros'];
                $estadoCupo = $data['estadoCupo'];
                break;
        }

        if ($redirect !== null && $terminate) {
            if (function_exists('redirigir')) {
                redirigir($redirect);
            }

            if (!headers_sent()) {
                header('Location: /' . ltrim($redirect, '/'));
            }

            exit;
        }

        return [
            'action'     => $action,
            'rubros'     => $rubros,
            'estadoCupo' => $estadoCupo,
            'categorias' => $categorias,
            'rubroEdit'  => $rubroEdit,
            'cupoJson'   => $cupoJson,
            'redirect'   => $redirect,
        ];
    }
}
