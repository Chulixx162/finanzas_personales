<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\RubroService;

/**
 * Controlador POO para CRUD de rubros y control de cupo presupuestal.
 */
class RubroController
{
    private RubroService $service;

    public function __construct(?RubroService $service = null)
    {
        $this->service = $service ?? new RubroService();
    }

    /**
     * Despacha la acción solicitada (store, update, delete, create, edit o index).
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @return array{
     *     action: string,
     *     rubros: array<int, array<string, mixed>>,
     *     estadoCupo: array<string, mixed>,
     *     categorias: array<int, array<string, mixed>>,
     *     rubroEdit: ?array<string, mixed>,
     *     cupoJson: string,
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

        $rubros     = [];
        $estadoCupo = [];
        $categorias = [];
        $rubroEdit  = null;
        $cupoJson   = '';
        $redirect   = null;

        switch ($action) {
            case 'store':
                if ($httpMethod === 'POST') {
                    $result   = $this->service->store($resolvedUserId, $post);
                    $redirect = $result['redirect'];
                }
                break;

            case 'update':
                if ($httpMethod === 'POST') {
                    $result   = $this->service->update($resolvedUserId, $post);
                    $redirect = $result['redirect'];
                }
                break;

            case 'delete':
                $result   = $this->service->delete($resolvedUserId, $query['id'] ?? null);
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
