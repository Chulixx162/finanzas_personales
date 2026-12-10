<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CategoryModel;

/**
 * Reglas de negocio y validaciones para gestión de categorías.
 */
class CategoryService
{
    private const LIST_VIEW   = 'views/categories/index.php';
    private const CREATE_VIEW = 'views/categories/create.php';
    private const EDIT_VIEW   = 'views/categories/editar.php';

    private CategoryModel $model;

    public function __construct(?CategoryModel $model = null)
    {
        $this->model = $model ?? new CategoryModel();
    }

    /**
     * Catálogo de mensajes de respuesta en vistas.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function messages(): array
    {
        return [
            'creada'            => ['ok',    'Categoría creada correctamente.'],
            'actualizada'       => ['ok',    'Categoría actualizada correctamente.'],
            'eliminada'         => ['ok',    'Categoría eliminada correctamente.'],
            'nombre_vacio'      => ['error', 'El nombre de la categoría es obligatorio.'],
            'nombre_largo'      => ['error', 'El nombre no puede superar los 50 caracteres.'],
            'descripcion_larga' => ['error', 'La descripción no puede superar los 255 caracteres.'],
            'duplicada'         => ['error', 'Ya tienes una categoría con ese nombre.'],
            'no_existe'         => ['error', 'La categoría no existe o no tienes permisos sobre ella.'],
            'con_relaciones'    => ['error', 'No se puede eliminar: la categoría tiene rubros o movimientos asociados.'],
            'error_guardar'     => ['error', 'No se pudo guardar la categoría. Inténtalo de nuevo.'],
        ];
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    public function resolveNotice(?string $noticeKey): ?array
    {
        $catalog = $this->messages();

        return $catalog[$noticeKey ?? ''] ?? null;
    }

    /**
     * Valida nombre y descripción de la categoría. Devuelve el código de error o null.
     */
    public function validate(string $name, string $description): ?string
    {
        if ($name === '') {
            return 'nombre_vacio';
        }

        if (mb_strlen($name) > 50) {
            return 'nombre_largo';
        }

        if (mb_strlen($description) > 255) {
            return 'descripcion_larga';
        }

        return null;
    }

    /**
     * @return array<int, array{id: int, nombre: string, descripcion: string}>
     */
    public function listByUser(int $userId): array
    {
        return $this->model->findAllByUser($userId);
    }

    /**
     * @return array{id: int, nombre: string, descripcion: string}|null
     */
    public function getForEdit(int $userId, mixed $rawId): ?array
    {
        $id = filter_var($rawId, FILTER_VALIDATE_INT);

        if ($id === false || (int) $id <= 0) {
            return null;
        }

        return $this->model->findById($userId, (int) $id);
    }

    /**
     * @return array{ok: bool, redirect: string}
     */
    public function store(int $userId, string $nameInput, string $descriptionInput): array
    {
        $name        = trim($nameInput);
        $description = trim($descriptionInput);

        $error = $this->validate($name, $description);
        if ($error !== null) {
            return ['ok' => false, 'redirect' => self::CREATE_VIEW . '?aviso=' . $error];
        }

        if ($this->model->nameExists($userId, $name)) {
            return ['ok' => false, 'redirect' => self::CREATE_VIEW . '?aviso=duplicada'];
        }

        $saved = $this->model->create($userId, $name, $description);

        return [
            'ok'       => $saved,
            'redirect' => $saved ? self::LIST_VIEW . '?aviso=creada' : self::CREATE_VIEW . '?aviso=error_guardar',
        ];
    }

    /**
     * @return array{ok: bool, redirect: string}
     */
    public function update(int $userId, mixed $rawId, string $nameInput, string $descriptionInput): array
    {
        $id          = filter_var($rawId, FILTER_VALIDATE_INT);
        $name        = trim($nameInput);
        $description = trim($descriptionInput);

        if ($id === false || (int) $id <= 0 || !$this->model->findById($userId, (int) $id)) {
            return ['ok' => false, 'redirect' => self::LIST_VIEW . '?aviso=no_existe'];
        }

        $categoryId = (int) $id;
        $editUrl    = self::EDIT_VIEW . '?id=' . $categoryId;

        $error = $this->validate($name, $description);
        if ($error !== null) {
            return ['ok' => false, 'redirect' => $editUrl . '&aviso=' . $error];
        }

        if ($this->model->nameExists($userId, $name, $categoryId)) {
            return ['ok' => false, 'redirect' => $editUrl . '&aviso=duplicada'];
        }

        $saved = $this->model->update($userId, $categoryId, $name, $description);

        return [
            'ok'       => $saved,
            'redirect' => $saved ? self::LIST_VIEW . '?aviso=actualizada' : $editUrl . '&aviso=error_guardar',
        ];
    }

    /**
     * @return array{ok: bool, redirect: string}
     */
    public function delete(int $userId, mixed $rawId): array
    {
        $id = filter_var($rawId, FILTER_VALIDATE_INT);

        if ($id === false || (int) $id <= 0 || !$this->model->findById($userId, (int) $id)) {
            return ['ok' => false, 'redirect' => self::LIST_VIEW . '?aviso=no_existe'];
        }

        $categoryId = (int) $id;
        $relations  = $this->model->countRelations($userId, $categoryId);

        if ($relations['rubros'] > 0 || $relations['movimientos'] > 0) {
            return ['ok' => false, 'redirect' => self::LIST_VIEW . '?aviso=con_relaciones'];
        }

        $deleted = $this->model->delete($userId, $categoryId);

        return [
            'ok'       => $deleted,
            'redirect' => self::LIST_VIEW . '?aviso=' . ($deleted ? 'eliminada' : 'con_relaciones'),
        ];
    }
}
