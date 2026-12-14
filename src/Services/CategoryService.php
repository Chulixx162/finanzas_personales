<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CategoryModel;

/**
 * Reglas de negocio y validaciones para gestión de categorías.
 *
 * Controla la validación de longitud y obligatoriedad del nombre, detección de duplicados
 * por usuario, verificación de propiedad e integridad referencial previa a la eliminación.
 */
class CategoryService
{
    /**
     * Ruta de la vista de listado de categorías.
     *
     * @var string
     */
    private const LIST_VIEW   = 'views/categories/index.php';

    /**
     * Ruta de la vista de creación de categorías.
     *
     * @var string
     */
    private const CREATE_VIEW = 'views/categories/create.php';

    /**
     * Ruta de la vista de edición de categorías.
     *
     * @var string
     */
    private const EDIT_VIEW   = 'views/categories/editar.php';

    /**
     * Modelo de persistencia de categorías.
     *
     * @var CategoryModel
     */
    private CategoryModel $model;

    /**
     * Inicializa el servicio de categorías.
     *
     * @param CategoryModel|null $model Modelo de categorías (por defecto instancia nueva).
     */
    public function __construct(?CategoryModel $model = null)
    {
        $this->model = $model ?? new CategoryModel();
    }

    /**
     * Catálogo de mensajes de respuesta en vistas.
     *
     * @return array<string, array{0: string, 1: string}> Mapa de código de aviso a par [tipo, mensaje].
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
            'csrf_invalido'     => ['error', 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.'],
        ];
    }

    /**
     * Resuelve el mensaje de notificación correspondiente a una clave de aviso.
     *
     * @param string|null $noticeKey Clave de aviso recibida por query string.
     * @return array{0: string, 1: string}|null Par [tipo, mensaje] o null si la clave no existe.
     */
    public function resolveNotice(?string $noticeKey): ?array
    {
        $catalog = $this->messages();

        return $catalog[$noticeKey ?? ''] ?? null;
    }

    /**
     * Valida nombre y descripción de la categoría. Devuelve el código de error o null.
     *
     * Verifica que el nombre no esté vacío, no exceda 50 caracteres y que la descripción
     * no supere los 255 caracteres.
     *
     * @param string $name        Nombre depurado de la categoría.
     * @param string $description Descripción depurada de la categoría.
     * @return string|null Código de error ('nombre_vacio', 'nombre_largo', 'descripcion_larga') o null si es válido.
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
     * Lista todas las categorías pertenecientes al usuario indicado.
     *
     * @param int $userId Identificador del usuario propietario.
     * @return array<int, array{id: int, nombre: string, descripcion: string}> Listado de categorías del usuario.
     */
    public function listByUser(int $userId): array
    {
        return $this->model->findAllByUser($userId);
    }

    /**
     * Obtiene una categoría para edición verificando identificador entero positivo y propiedad.
     *
     * @param int   $userId Identificador del usuario autenticado.
     * @param mixed $rawId  Identificador crudo de la categoría recibido desde la petición.
     * @return array{id: int, nombre: string, descripcion: string}|null Datos de la categoría o null si es inválida.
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
     * Valida y registra una nueva categoría para el usuario autenticado.
     *
     * Aplica trim a los campos, valida longitudes mediante validate(), comprueba unicidad
     * del nombre por usuario y persiste el registro en base de datos.
     *
     * @param int    $userId           Identificador del usuario autenticado.
     * @param string $nameInput        Nombre ingresado en el formulario.
     * @param string $descriptionInput Descripción ingresada en el formulario.
     * @return array{ok: bool, redirect: string} Resultado de creación y ruta de redirección.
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
     * Valida propiedad, reglas de formato y actualiza una categoría existente.
     *
     * Verifica que el ID sea un entero positivo perteneciente al usuario, valida longitud
     * de nombre y descripción, comprueba que no exista otra categoría con el mismo nombre
     * y ejecuta la actualización.
     *
     * @param int    $userId           Identificador del usuario autenticado.
     * @param mixed  $rawId            Identificador crudo de la categoría a modificar.
     * @param string $nameInput        Nuevo nombre ingresado.
     * @param string $descriptionInput Nueva descripción ingresada.
     * @return array{ok: bool, redirect: string} Resultado de actualización y ruta de redirección.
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
     * Elimina una categoría verificando propiedad y ausencia de rubros o movimientos asociados.
     *
     * @param int   $userId Identificador del usuario autenticado.
     * @param mixed $rawId  Identificador crudo de la categoría a eliminar.
     * @return array{ok: bool, redirect: string} Resultado de eliminación y ruta de redirección.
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
