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
 *
 * Atiende el adaptador `controllers/transactionsController.php` y las vistas en `views/transactions/`.
 */
class TransactionController extends Controller
{
    /**
     * Monto máximo permitido para un movimiento financiero (DECIMAL(12,2)).
     *
     * @var float
     */
    public const MAX_MONTO = EntityValidator::MAX_DECIMAL_12_2;

    /**
     * Modelo de acceso a datos para movimientos, filtros y alertas presupuestarias.
     *
     * @var TransactionModel
     */
    private TransactionModel $transactionModel;

    /**
     * Inicializa el controlador con el modelo de transacciones.
     *
     * @param ?TransactionModel $transactionModel Modelo de movimientos (opcional, se instancia por defecto).
     */
    public function __construct(?TransactionModel $transactionModel = null)
    {
        $this->transactionModel = $transactionModel ?? new TransactionModel();
    }

    /**
     * Despacha la acción solicitada y devuelve los datos requeridos por la vista.
     *
     * Ruta/Acción: `GET|POST controllers/transactionsController.php?action=index|create|store|edit|update`.
     * Validaciones: exige usuario autenticado mediante {@see Auth::requireAuth()} y resuelve la acción
     * desde `$action` o `$_GET['action']` (por defecto `'index'`).
     *
     * @param ?string $action Nombre de la acción a despachar (opcional; fallback a `$_GET['action']`).
     * @return array<string, mixed> Datos requeridos por la vista correspondiente (en `store` y `update` redirige).
     *
     * @throws \RuntimeException Si falla la autenticación con callback personalizado o la consulta de datos.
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
     * Ruta/Acción: `GET views/transactions/index.php` (`action=index`).
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}) y normaliza
     * los filtros de `$_GET` contra las categorías válidas del usuario.
     *
     * @param ?int $userId ID del usuario autenticado (opcional).
     * @return array<string, mixed> Catálogo de categorías, filtros activos, movimientos, resumen y alerta de presupuesto.
     *
     * @throws \RuntimeException Si falla la autenticación o la consulta en base de datos.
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
     * Ruta/Acción: `GET views/transactions/create.php` (`action=create`).
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}).
     *
     * @param ?int $userId ID del usuario autenticado (opcional).
     * @return array<string, mixed> Arreglo con la clave `'rubros'` disponible para selección.
     *
     * @throws \RuntimeException Si falla la autenticación o la consulta de rubros.
     */
    public function create(?int $userId = null): array
    {
        $uid = $userId ?? Auth::requireAuth();

        return [
            'rubros' => $this->transactionModel->getRubrosForSelect($uid),
            'csrf'   => Csrf::token(),
        ];
    }

    /**
     * Valida CSRF, monto/tipo, instancia `Ingreso` o `Gasto`, registra el movimiento
     * y agrega parámetros de alerta si el gasto supera el 80 % o 100 % del presupuesto.
     *
     * Ruta/Acción: `POST controllers/transactionsController.php?action=store`.
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}), método HTTP POST,
     * token CSRF mediante {@see verifyCsrf()} y validación de entidad (`id_rubro > 0`, `tipo` válido,
     * `0 < monto <= MAX_MONTO`, fecha y descripción <= 255) mediante {@see buildValidatedMovement()}.
     * Responsabilidades: persiste el movimiento con {@see TransactionModel::create()} y redirige con resultado y alertas.
     *
     * @param ?int $userId ID del usuario autenticado (opcional).
     * @return never
     */
    public function store(?int $userId = null): never
    {
        $uid = $userId ?? Auth::requireAuth();

        if (!$this->isPost()) {
            $this->redirect('views/transactions/index.php');
        }

        if (!$this->verifyCsrf()) {
            $this->redirect('views/transactions/index.php?error=' . urlencode('La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.'));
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
     * Ruta/Acción: `GET views/transactions/edit.php?id={id}` (`action=edit`).
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}), convierte `$_GET['id']`
     * a entero positivo y consulta el movimiento asegurando pertenencia al usuario.
     * Responsabilidades: retorna el movimiento encontrado (o `null`), los rubros disponibles y el token CSRF.
     *
     * @param ?int $userId ID del usuario autenticado (opcional).
     * @return array<string, mixed> Claves `'movimiento'`, `'rubros'` y `'csrf'`.
     *
     * @throws \RuntimeException Si falla la autenticación o la consulta en base de datos.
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
     *
     * Ruta/Acción: `POST controllers/transactionsController.php?action=update`.
     * Validaciones:
     * - Exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}) y método HTTP POST.
     * - Verifica token CSRF mediante {@see verifyCsrf()}.
     * - Valida `id_movimiento > 0`, fecha normalizada con {@see TransactionModel::normalizeMovementDate()} y
     *   construcción de entidad con {@see buildValidatedMovement()}.
     * Responsabilidades: actualiza el registro vía {@see TransactionModel::update()} verificando pertenencia y redirige
     * al listado con mensajes de éxito/error y parámetros de alerta presupuestaria.
     *
     * @param ?int $userId ID del usuario autenticado (opcional).
     * @return never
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
     * Valida los datos de entrada e instancia `Ingreso` o `Gasto` mediante `Movimiento::crearDesdeTipo()`.
     *
     * @param int    $idRubro      Identificador del rubro asociado (debe ser mayor a 0).
     * @param string $tipo         Tipo de movimiento (`Movimiento::TIPO_INGRESO` o `Movimiento::TIPO_GASTO`).
     * @param float  $monto        Monto positivo menor o igual a {@see MAX_MONTO}.
     * @param string $fecha        Fecha del movimiento normalizada.
     * @param string $descripcion  Descripción opcional del movimiento.
     * @param ?int   $idMovimiento Identificador del movimiento en edición (null al crear).
     * @return ?Movimiento Instancia validada de `Ingreso` o `Gasto`, o `null` si algún parámetro es inválido.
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
