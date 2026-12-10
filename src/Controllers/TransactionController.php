<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Entities\EntityValidator;
use App\Entities\Movimiento;
use App\Models\TransactionModel;
use InvalidArgumentException;

/**
 * Controlador POO para la gestión de movimientos financieros (ingresos y gastos).
 */
class TransactionController extends Controller
{
    public const MAX_MONTO = EntityValidator::MAX_DECIMAL_12_2;

    private TransactionModel $transactionModel;

    public function __construct(?TransactionModel $transactionModel = null)
    {
        $this->transactionModel = $transactionModel ?? new TransactionModel();
    }

    /**
     * Despacha la acción solicitada y devuelve los datos requeridos por la vista.
     *
     * @return array<string, mixed>
     */
    public function handle(?string $action = null): array
    {
        $userId          = Auth::requireAuth();
        $resolvedAction  = $action ?? (is_string($_GET['action'] ?? null) ? $_GET['action'] : 'index');

        return match ($resolvedAction) {
            'store'  => $this->store($userId),
            'create' => $this->create($userId),
            'edit'   => $this->edit($userId),
            'update' => $this->update($userId),
            default  => $this->index($userId),
        };
    }

    /**
     * Lista movimientos filtrados, totales y estado de alerta del presupuesto mensual.
     *
     * @return array<string, mixed>
     */
    public function index(?int $userId = null): array
    {
        $uid         = $userId ?? Auth::requireAuth();
        $categorias  = $this->transactionModel->getCategoriesForFilter($uid);
        $filtros     = $this->transactionModel->normalizeFilters($_GET, $categorias);
        $movimientos = $this->transactionModel->getFiltered($uid, $filtros);
        $resumen     = $this->transactionModel->summarize($movimientos);
        $hayFiltros  = $this->transactionModel->hasActiveFilters($filtros);

        return [
            'categorias'        => $categorias,
            'filtros'           => $filtros,
            'movimientos'       => $movimientos,
            'resumen'           => $resumen,
            'hayFiltros'        => $hayFiltros,
            'alertaPresupuesto' => $this->transactionModel->evaluateBudgetAlert($uid),
        ];
    }

    /**
     * Prepara los rubros disponibles para el formulario de creación de movimientos.
     *
     * @return array<string, mixed>
     */
    public function create(?int $userId = null): array
    {
        $uid = $userId ?? Auth::requireAuth();

        return [
            'rubros' => $this->transactionModel->getRubrosForSelect($uid),
        ];
    }

    /**
     * Valida monto/tipo, instancia Ingreso o Gasto, registra el movimiento
     * y agrega parámetros de alerta si el gasto supera el 80 % o 100 % del presupuesto.
     */
    public function store(?int $userId = null): never
    {
        $uid = $userId ?? Auth::requireAuth();

        if (!$this->isPost()) {
            $this->redirect('views/transactions/index.php');
        }

        $idRubro     = (int) ($_POST['id_rubro'] ?? 0);
        $tipo        = is_string($_POST['tipo'] ?? null) ? trim($_POST['tipo']) : '';
        $monto       = (float) ($_POST['monto'] ?? 0);
        $fechaInput  = is_string($_POST['fecha'] ?? null) && trim($_POST['fecha']) !== ''
            ? trim($_POST['fecha'])
            : date('Y-m-d H:i:s');
        $descripcion = is_string($_POST['descripcion'] ?? null) ? trim($_POST['descripcion']) : '';

        $creado     = false;
        $movimiento = $this->buildValidatedMovement($idRubro, $tipo, $monto, $fechaInput, $descripcion);

        if ($movimiento !== null) {
            $creado = $this->transactionModel->create($uid, $movimiento);
        }

        $destino = $creado
            ? 'success=created'
            : 'error=' . urlencode('No se pudo registrar el movimiento. Revisa los datos.');

        if ($creado && $movimiento !== null) {
            $destino .= $this->transactionModel->budgetAlertQueryParams($uid, $movimiento);
        }

        $this->redirect('views/transactions/index.php?' . $destino);
    }

    /**
     * Prepara los datos para editar un movimiento existente.
     *
     * @return array<string, mixed>
     */
    public function edit(?int $userId = null): array
    {
        $uid          = $userId ?? Auth::requireAuth();
        $movementId   = (int) ($_GET['id'] ?? 0);
        $movimiento   = $movementId > 0 ? $this->transactionModel->findById($uid, $movementId) : null;
        $rubros       = $this->transactionModel->getRubrosForSelect($uid);

        return [
            'movimiento' => $movimiento,
            'rubros'     => $rubros,
            'csrf'       => Csrf::token(),
        ];
    }

    /**
     * Actualiza un movimiento existente validando CSRF, monto, tipo y pertenencia.
     */
    public function update(?int $userId = null): never
    {
        $uid = $userId ?? Auth::requireAuth();

        if (!$this->isPost()) {
            $this->redirect('views/transactions/index.php');
        }

        $movementId = (int) ($_POST['id_movimiento'] ?? 0);
        $volver     = 'views/transactions/edit.php?id=' . $movementId . '&';

        if (!$this->verifyCsrf()) {
            $this->redirect($volver . 'error=' . urlencode('La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.'));
        }

        $idRubro     = (int) ($_POST['id_rubro'] ?? 0);
        $tipo        = is_string($_POST['tipo'] ?? null) ? trim($_POST['tipo']) : '';
        $monto       = (float) ($_POST['monto'] ?? 0);
        $fecha       = $this->transactionModel->normalizeMovementDate($_POST['fecha'] ?? '');
        $descripcion = is_string($_POST['descripcion'] ?? null) ? trim($_POST['descripcion']) : '';

        if ($movementId <= 0 || $fecha === null) {
            $this->redirect($volver . 'error=' . urlencode('Revisa los datos: el monto, la fecha, el rubro y la descripción (máx. 255 caracteres).'));
        }

        $movimiento = $this->buildValidatedMovement($idRubro, $tipo, $monto, $fecha, $descripcion, $movementId);

        if ($movimiento === null) {
            $this->redirect($volver . 'error=' . urlencode('Revisa los datos: el monto, la fecha, el rubro y la descripción (máx. 255 caracteres).'));
        }

        if (!$this->transactionModel->update($uid, $movimiento)) {
            $this->redirect($volver . 'error=' . urlencode('No se pudo actualizar el movimiento.'));
        }

        $this->redirect(
            'views/transactions/index.php?success=updated'
            . $this->transactionModel->budgetAlertQueryParams($uid, $movimiento)
        );
    }

    /**
     * Valida los datos de entrada e instancia Ingreso o Gasto mediante Movimiento::crearDesdeTipo().
     */
    private function buildValidatedMovement(
        int $idRubro,
        string $tipo,
        float $monto,
        string $fecha,
        string $descripcion,
        ?int $idMovimiento = null
    ): ?Movimiento {
        if (
            $idRubro <= 0 ||
            !in_array($tipo, [Movimiento::TIPO_INGRESO, Movimiento::TIPO_GASTO], true) ||
            $monto <= 0.0 ||
            $monto > self::MAX_MONTO
        ) {
            return null;
        }

        try {
            return Movimiento::crearDesdeTipo(
                tipo: $tipo,
                idRubro: $idRubro,
                monto: $monto,
                fecha: $fecha,
                descripcion: $descripcion,
                idMovimiento: $idMovimiento
            );
        } catch (InvalidArgumentException $e) {
            return null;
        }
    }
}
