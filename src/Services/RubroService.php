<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RubroModel;

/**
 * Lógica de negocio para listado, creación, edición y eliminación de rubros.
 *
 * Coordina la preparación de formularios, validaciones de entrada, control de propiedad
 * y verificación de cupo mensual mediante RubroQuotaService.
 */
class RubroService
{
    /**
     * Monto máximo permitido para el valor proyectado de un rubro.
     *
     * @var float
     */
    public const MAX_AMOUNT = 9999999999.99;

    /**
     * Modelo de persistencia de rubros.
     *
     * @var RubroModel
     */
    private RubroModel $model;

    /**
     * Servicio de cálculo y validación de cupos mensuales frente al presupuesto.
     *
     * @var RubroQuotaService
     */
    private RubroQuotaService $quotaService;

    /**
     * Inicializa el servicio de rubros con sus dependencias.
     *
     * @param RubroModel|null        $model        Modelo de rubros (por defecto instancia nueva).
     * @param RubroQuotaService|null $quotaService Servicio de cupos (por defecto instancia ligada a $this->model).
     */
    public function __construct(?RubroModel $model = null, ?RubroQuotaService $quotaService = null)
    {
        $this->model        = $model ?? new RubroModel();
        $this->quotaService = $quotaService ?? new RubroQuotaService($this->model);
    }

    /**
     * Lista los rubros del usuario y el estado de su cupo presupuestal.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array{rubros: array<int, array<string, mixed>>, estadoCupo: array<string, mixed>} Listado de rubros y estado del cupo mensual.
     */
    public function listWithQuota(int $userId): array
    {
        return [
            'rubros'     => $this->model->findAllByUser($userId),
            'estadoCupo' => $this->quotaService->getQuotaStatus($userId),
        ];
    }

    /**
     * Prepara categorías y JSON de cupo para el formulario de creación (o redirige si el cupo está al 100%).
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array{blocked: bool, redirect: ?string, categorias: array<int, array<string, mixed>>, cupoJson: string} Datos del formulario o indicación de bloqueo por cupo agotado.
     */
    public function prepareCreate(int $userId): array
    {
        $status = $this->quotaService->getQuotaStatus($userId);

        if ($status['alcanzado']) {
            return [
                'blocked'    => true,
                'redirect'   => 'views/rubros/index.php?error=' . urlencode($this->quotaService->limitReachedMessage($status)),
                'categorias' => [],
                'cupoJson'   => '',
            ];
        }

        return [
            'blocked'    => false,
            'redirect'   => null,
            'categorias' => $this->model->getCategoriesForSelect($userId),
            'cupoJson'   => $this->quotaService->buildFrontendQuotaJson($userId),
        ];
    }

    /**
     * Prepara categorías, rubro a editar y JSON de cupo para el formulario de edición.
     *
     * Valida que el ID recibido sea un entero positivo perteneciente al usuario.
     *
     * @param int   $userId Identificador del usuario autenticado.
     * @param mixed $rawId  Identificador crudo del rubro recibido por parámetro.
     * @return array{categorias: array<int, array<string, mixed>>, rubroEdit: ?array<string, mixed>, cupoJson: string} Categorías disponibles, registro del rubro y JSON de cupo.
     */
    public function prepareEdit(int $userId, mixed $rawId): array
    {
        $id        = filter_var($rawId, FILTER_VALIDATE_INT);
        $rubroEdit = ($id !== false && (int) $id > 0) ? $this->model->findById($userId, (int) $id) : null;

        return [
            'categorias' => $this->model->getCategoriesForSelect($userId),
            'rubroEdit'  => $rubroEdit,
            'cupoJson'   => $rubroEdit !== null ? $this->quotaService->buildFrontendQuotaJson($userId, $rubroEdit) : '',
        ];
    }

    /**
     * Valida cupo presupuestal y crea un rubro nuevo.
     *
     * Verifica que el cupo mensual no esté agotado, valida ID de categoría positivo,
     * nombre no vacío, monto proyectado dentro del rango [0, MAX_AMOUNT], fechas no vacías
     * con orden cronológico y disponibilidad de cupo presupuestal antes de crear en BD.
     *
     * @param int                  $userId Identificador del usuario autenticado.
     * @param array<string, mixed> $input  Datos enviados desde el formulario de creación.
     * @return array{ok: bool, redirect: string} Resultado de la operación y ruta de redirección.
     */
    public function store(int $userId, array $input): array
    {
        $status = $this->quotaService->getQuotaStatus($userId);

        if ($status['alcanzado']) {
            return [
                'ok'       => false,
                'redirect' => 'views/rubros/index.php?error=' . urlencode($this->quotaService->limitReachedMessage($status)),
            ];
        }

        $categoryId = filter_var($input['id_categoria'] ?? null, FILTER_VALIDATE_INT);
        $name       = trim(is_string($input['nombre'] ?? null) ? $input['nombre'] : '');
        $amount     = (float) ($input['monto_proyectado'] ?? 0);
        $startDate  = is_string($input['fecha_inicio'] ?? null) ? $input['fecha_inicio'] : '';
        $endDate    = is_string($input['fecha_fin'] ?? null) ? $input['fecha_fin'] : '';

        $created = false;
        $error   = null;

        if (
            $categoryId !== false && (int) $categoryId > 0
            && $name !== ''
            && mb_strlen($name, 'UTF-8') <= 50
            && $amount >= 0
            && $amount <= self::MAX_AMOUNT
            && $startDate !== ''
            && $endDate !== ''
            && $endDate >= $startDate
        ) {
            $error = $this->quotaService->validateAgainstBudget($userId, $amount, $startDate, $endDate);

            if ($error === null) {
                $created = $this->model->create($userId, (int) $categoryId, $name, $amount, $startDate, $endDate);
            }
        }

        $query = $created
            ? 'success=created'
            : 'error=' . urlencode($error ?? 'No se pudo crear el rubro. Revisa los datos.');

        return [
            'ok'       => $created,
            'redirect' => 'views/rubros/index.php?' . $query,
        ];
    }

    /**
     * Valida propiedad, cupo presupuestal y actualiza un rubro existente.
     *
     * Valida IDs enteros positivos, nombre no vacío, monto dentro del rango [0, MAX_AMOUNT],
     * rango de fechas coherente, pertenencia del rubro al usuario y disponibilidad de cupo
     * mensual frente al presupuesto.
     *
     * @param int                  $userId Identificador del usuario autenticado.
     * @param array<string, mixed> $input  Datos enviados desde el formulario de edición.
     * @return array{ok: bool, redirect: string} Resultado de la operación y ruta de redirección.
     */
    public function update(int $userId, array $input): array
    {
        $rubroId    = filter_var($input['id_rubro'] ?? null, FILTER_VALIDATE_INT);
        $categoryId = filter_var($input['id_categoria'] ?? null, FILTER_VALIDATE_INT);
        $name       = trim(is_string($input['nombre'] ?? null) ? $input['nombre'] : '');
        $amount     = (float) ($input['monto_proyectado'] ?? 0);
        $startDate  = is_string($input['fecha_inicio'] ?? null) ? $input['fecha_inicio'] : '';
        $endDate    = is_string($input['fecha_fin'] ?? null) ? $input['fecha_fin'] : '';

        $updated = false;
        $error   = null;

        if (
            $rubroId !== false && (int) $rubroId > 0
            && $categoryId !== false && (int) $categoryId > 0
            && $name !== ''
            && mb_strlen($name, 'UTF-8') <= 50
            && $amount >= 0
            && $amount <= self::MAX_AMOUNT
            && $startDate !== ''
            && $endDate !== ''
            && $endDate >= $startDate
        ) {
            $currentRubro = $this->model->findById($userId, (int) $rubroId);

            if ($currentRubro === null) {
                $error = 'El rubro no existe o no tienes permisos.';
            } else {
                $error = $this->quotaService->validateAgainstBudget(
                    $userId,
                    $amount,
                    $startDate,
                    $endDate,
                    $currentRubro
                );

                if ($error === null) {
                    $updated = $this->model->update(
                        $userId,
                        (int) $rubroId,
                        (int) $categoryId,
                        $name,
                        $amount,
                        $startDate,
                        $endDate
                    );
                }
            }
        }

        $query = $updated
            ? 'success=updated'
            : 'error=' . urlencode($error ?? 'No se pudo actualizar el rubro. Revisa los datos.');

        return [
            'ok'       => $updated,
            'redirect' => 'views/rubros/index.php?' . $query,
        ];
    }

    /**
     * Elimina un rubro verificando que no tenga movimientos asociados.
     *
     * Valida que el identificador sea un entero positivo antes de invocar la eliminación
     * controlada en el modelo.
     *
     * @param int   $userId Identificador del usuario autenticado.
     * @param mixed $rawId  Identificador crudo del rubro a eliminar.
     * @return array{ok: bool, redirect: string} Resultado de la eliminación y ruta de redirección.
     */
    public function delete(int $userId, mixed $rawId): array
    {
        $id = filter_var($rawId, FILTER_VALIDATE_INT);

        if ($id === false || (int) $id <= 0) {
            return ['ok' => false, 'redirect' => 'views/rubros/index.php'];
        }

        $result = $this->model->delete($userId, (int) $id);

        if (!$result['success']) {
            return [
                'ok'       => false,
                'redirect' => 'views/rubros/index.php?error=' . urlencode((string) ($result['message'] ?? 'No se pudo eliminar el rubro.')),
            ];
        }

        return ['ok' => true, 'redirect' => 'views/rubros/index.php?success=deleted'];
    }
}
