<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Services\CategoryService;

/**
 * Controlador POO para CRUD y listado de categorías.
 *
 * Atiende el adaptador `controllers/categoriesController.php` y las vistas en `views/categories/`.
 */
class CategoryController
{
    /**
     * Ruta relativa de la vista principal de listado de categorías.
     *
     * @var string
     */
    private const LIST_VIEW = 'views/categories/index.php';

    /**
     * Servicio de negocio para la gestión de categorías de usuario.
     *
     * @var CategoryService
     */
    private CategoryService $service;

    /**
     * Inicializa el controlador con el servicio de categorías.
     *
     * @param ?CategoryService $service Servicio de categorías (opcional, se instancia por defecto).
     */
    public function __construct(?CategoryService $service = null)
    {
        $this->service = $service ?? new CategoryService();
    }

    /**
     * Despacha la acción solicitada (`store`, `update`, `delete`, `edit` o `index`).
     *
     * Ruta/Acción: `GET|POST controllers/categoriesController.php?action=index|store|update|delete|edit`.
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}), requiere método HTTP POST
     * para `store` y `update` (redirigiendo al listado si no coincide), normaliza `nombre` y `descripcion` como cadenas
     * y delega las reglas de longitud/unicidad y pertenencia al usuario a {@see CategoryService}.
     * Responsabilidades: ejecuta la operación CRUD o prepara el catálogo/registro en edición y los avisos de vista.
     *
     * @param array<string, mixed> $query     Parámetros GET (`action`, `aviso`, `id`).
     * @param array<string, mixed> $post      Datos POST (`id`, `nombre`, `descripcion`).
     * @param string               $method    Método HTTP de la petición.
     * @param ?int                 $userId    ID del usuario autenticado (opcional).
     * @param bool                 $terminate Indica si debe ejecutar redirección HTTP y terminar en acciones con redirect.
     * @return array{
     *     action: string,
     *     mensajes: array<string, array{0: string, 1: string}>,
     *     aviso: ?array{0: string, 1: string},
     *     categorias: array<int, array<string, mixed>>,
     *     categoriaEdit: ?array<string, mixed>,
     *     redirect: ?string
     * } Estado de respuesta con datos para la vista y ruta de redirección si aplica.
     *
     * @throws \RuntimeException Si falla la autenticación con callback personalizado o la consulta en base de datos.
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
        $noticeKey      = is_string($query['aviso'] ?? null) ? $query['aviso'] : null;

        $mensajes      = $this->service->messages();
        $aviso         = $this->service->resolveNotice($noticeKey);
        $categorias    = [];
        $categoriaEdit = null;
        $redirect      = null;

        $csrfToken = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;

        switch ($action) {
            case 'store':
                if ($httpMethod !== 'POST') {
                    $redirect = self::LIST_VIEW;
                    break;
                }

                if (!Csrf::validate($csrfToken)) {
                    $redirect = self::LIST_VIEW . '?aviso=csrf_invalido';
                    break;
                }

                $result   = $this->service->store(
                    $resolvedUserId,
                    is_string($post['nombre'] ?? null) ? $post['nombre'] : '',
                    is_string($post['descripcion'] ?? null) ? $post['descripcion'] : ''
                );
                $redirect = $result['redirect'];
                break;

            case 'update':
                if ($httpMethod !== 'POST') {
                    $redirect = self::LIST_VIEW;
                    break;
                }

                if (!Csrf::validate($csrfToken)) {
                    $redirect = self::LIST_VIEW . '?aviso=csrf_invalido';
                    break;
                }

                $result   = $this->service->update(
                    $resolvedUserId,
                    $post['id'] ?? null,
                    is_string($post['nombre'] ?? null) ? $post['nombre'] : '',
                    is_string($post['descripcion'] ?? null) ? $post['descripcion'] : ''
                );
                $redirect = $result['redirect'];
                break;

            case 'delete':
                if ($httpMethod !== 'POST') {
                    $redirect = self::LIST_VIEW;
                    break;
                }

                if (!Csrf::validate($csrfToken)) {
                    $redirect = self::LIST_VIEW . '?aviso=csrf_invalido';
                    break;
                }

                $result   = $this->service->delete($resolvedUserId, $post['id'] ?? $query['id'] ?? null);
                $redirect = $result['redirect'];
                break;

            case 'edit':
                $categoriaEdit = $this->service->getForEdit($resolvedUserId, $query['id'] ?? null);
                break;

            default:
                $categorias = $this->service->listByUser($resolvedUserId);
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
            'action'        => $action,
            'mensajes'      => $mensajes,
            'aviso'         => $aviso,
            'categorias'    => $categorias,
            'categoriaEdit' => $categoriaEdit,
            'redirect'      => $redirect,
        ];
    }
}
