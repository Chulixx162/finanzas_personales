<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\CategoryService;

/**
 * Controlador POO para CRUD y listado de categorías.
 */
class CategoryController
{
    private const LIST_VIEW = 'views/categories/index.php';

    private CategoryService $service;

    public function __construct(?CategoryService $service = null)
    {
        $this->service = $service ?? new CategoryService();
    }

    /**
     * Despacha la acción solicitada (store, update, delete, edit o index).
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @return array{
     *     action: string,
     *     mensajes: array<string, array{0: string, 1: string}>,
     *     aviso: ?array{0: string, 1: string},
     *     categorias: array<int, array<string, mixed>>,
     *     categoriaEdit: ?array<string, mixed>,
     *     redirect: ?string
     * }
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

        switch ($action) {
            case 'store':
                if ($httpMethod !== 'POST') {
                    $redirect = self::LIST_VIEW;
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

                $result   = $this->service->update(
                    $resolvedUserId,
                    $post['id'] ?? null,
                    is_string($post['nombre'] ?? null) ? $post['nombre'] : '',
                    is_string($post['descripcion'] ?? null) ? $post['descripcion'] : ''
                );
                $redirect = $result['redirect'];
                break;

            case 'delete':
                $result   = $this->service->delete($resolvedUserId, $query['id'] ?? null);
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
