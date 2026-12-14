<?php

declare(strict_types=1);

namespace App\Entities;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Entidad base abstracta para los movimientos financieros (ingresos y gastos).
 *
 * Corresponde a la tabla `movimientos` en database/schema.sql.
 */
abstract class Movimiento
{
    /**
     * Tipo ENUM correspondiente a movimientos de ingreso.
     *
     * @var string
     */
    public const TIPO_INGRESO = 'ingreso';

    /**
     * Tipo ENUM correspondiente a movimientos de gasto.
     *
     * @var string
     */
    public const TIPO_GASTO   = 'gasto';

    /**
     * Identificador único del movimiento (null si aún no ha sido persistido).
     *
     * @var int|null
     */
    private ?int $idMovimiento = null;

    /**
     * Identificador del rubro al que pertenece el movimiento.
     *
     * @var int
     */
    private int $idRubro;

    /**
     * Monto monetario positivo del movimiento.
     *
     * @var float
     */
    private float $monto;

    /**
     * Fecha y hora del movimiento financiero.
     *
     * @var DateTimeImmutable
     */
    private DateTimeImmutable $fecha;

    /**
     * Descripción opcional del movimiento (máximo 255 caracteres).
     *
     * @var string|null
     */
    private ?string $descripcion = null;

    /**
     * Construye un movimiento financiero validado.
     *
     * @param int $idRubro Identificador del rubro asociado.
     * @param float $monto Monto positivo del movimiento.
     * @param DateTimeInterface|string|null $fecha Fecha del movimiento o null para usar la actual.
     * @param string|null $descripcion Descripción opcional del movimiento.
     * @param int|null $idMovimiento Identificador existente o null para nuevo registro.
     * @throws InvalidArgumentException Si algún atributo incumple las reglas de validación.
     */
    public function __construct(
        int $idRubro,
        float $monto,
        DateTimeInterface|string|null $fecha = null,
        ?string $descripcion = null,
        ?int $idMovimiento = null
    ) {
        $this->setIdMovimiento($idMovimiento);
        $this->setIdRubro($idRubro);
        $this->setMonto($monto);
        $this->setFecha($fecha ?? new DateTimeImmutable());
        $this->setDescripcion($descripcion);
    }

    /**
     * Devuelve el tipo ENUM del movimiento ('ingreso' o 'gasto').
     *
     * @return string Tipo del movimiento.
     */
    abstract public function getTipo(): string;

    /**
     * Devuelve la etiqueta legible del tipo de movimiento.
     *
     * @return string Etiqueta para presentación en interfaz.
     */
    abstract public function getEtiqueta(): string;

    /**
     * Devuelve +1 para ingresos o -1 para gastos.
     *
     * @return int Factor de signo (+1 o -1).
     */
    abstract public function getSigno(): int;

    /**
     * Calcula el impacto neto del movimiento sobre el balance del usuario.
     *
     * @return float Impacto con signo sobre el balance.
     */
    abstract public function calcularImpactoBalance(): float;

    /**
     * Obtiene el identificador del movimiento.
     *
     * @return int|null Identificador del movimiento o null si no está persistido.
     */
    public function getIdMovimiento(): ?int
    {
        return $this->idMovimiento;
    }

    /**
     * Establece el identificador del movimiento.
     *
     * @param int|null $idMovimiento Identificador positivo o null.
     * @return void
     * @throws InvalidArgumentException Si el identificador no es un entero positivo.
     */
    public function setIdMovimiento(?int $idMovimiento): void
    {
        $this->idMovimiento = $idMovimiento === null
            ? null
            : EntityValidator::validatePositiveInt($idMovimiento, 'id_movimiento');
    }

    /**
     * Obtiene el identificador del rubro asociado.
     *
     * @return int Identificador del rubro.
     */
    public function getIdRubro(): int
    {
        return $this->idRubro;
    }

    /**
     * Establece el identificador del rubro asociado.
     *
     * @param int $idRubro Identificador positivo del rubro.
     * @return void
     * @throws InvalidArgumentException Si el identificador del rubro no es positivo.
     */
    public function setIdRubro(int $idRubro): void
    {
        $this->idRubro = EntityValidator::validatePositiveInt($idRubro, 'id_rubro');
    }

    /**
     * Obtiene el monto monetario del movimiento.
     *
     * @return float Monto del movimiento.
     */
    public function getMonto(): float
    {
        return $this->monto;
    }

    /**
     * Establece el monto del movimiento (> 0 según chk_movimientos_monto y triggers).
     *
     * @param float $monto Monto estrictamente positivo.
     * @return void
     * @throws InvalidArgumentException Si el monto es menor o igual a cero, no finito o excede DECIMAL(12,2).
     */
    public function setMonto(float $monto): void
    {
        $this->monto = EntityValidator::validateDecimal($monto, 'monto', true);
    }

    /**
     * Obtiene la fecha y hora del movimiento.
     *
     * @return DateTimeImmutable Fecha del movimiento.
     */
    public function getFecha(): DateTimeImmutable
    {
        return $this->fecha;
    }

    /**
     * Establece la fecha y hora del movimiento.
     *
     * @param DateTimeInterface|string $fecha Fecha u hora del movimiento.
     * @return void
     * @throws InvalidArgumentException Si la fecha está vacía o tiene un formato inválido.
     */
    public function setFecha(DateTimeInterface|string $fecha): void
    {
        $this->fecha = EntityValidator::parseDateTime($fecha, 'fecha');
    }

    /**
     * Obtiene la descripción opcional del movimiento.
     *
     * @return string|null Descripción del movimiento o null.
     */
    public function getDescripcion(): ?string
    {
        return $this->descripcion;
    }

    /**
     * Establece la descripción opcional del movimiento.
     *
     * @param string|null $descripcion Descripción opcional (máximo 255 caracteres).
     * @return void
     * @throws InvalidArgumentException Si la descripción excede 255 caracteres.
     */
    public function setDescripcion(?string $descripcion): void
    {
        $this->descripcion = EntityValidator::validateOptionalString($descripcion, 'descripcion', 255);
    }

    /**
     * Fábrica polimórfica que instancia Ingreso o Gasto según el tipo indicado.
     *
     * @param string $tipo Tipo de movimiento (`'ingreso'` o `'gasto'`).
     * @param int $idRubro Identificador del rubro asociado.
     * @param float $monto Monto positivo del movimiento.
     * @param DateTimeInterface|string|null $fecha Fecha opcional del movimiento.
     * @param string|null $descripcion Descripción opcional del movimiento.
     * @param int|null $idMovimiento Identificador existente o null.
     * @return self Instancia de {@see Ingreso} o {@see Gasto}.
     * @throws InvalidArgumentException Si el tipo no es válido o falla alguna validación de campo.
     */
    public static function crearDesdeTipo(
        string $tipo,
        int $idRubro,
        float $monto,
        DateTimeInterface|string|null $fecha = null,
        ?string $descripcion = null,
        ?int $idMovimiento = null
    ): self {
        $normalizedTipo = mb_strtolower(trim($tipo), 'UTF-8');

        return match ($normalizedTipo) {
            self::TIPO_INGRESO => new Ingreso($idRubro, $monto, $fecha, $descripcion, $idMovimiento),
            self::TIPO_GASTO   => new Gasto($idRubro, $monto, $fecha, $descripcion, $idMovimiento),
            default            => throw new InvalidArgumentException(
                sprintf('Tipo de movimiento no válido: "%s". Debe ser "ingreso" o "gasto".', $tipo)
            ),
        };
    }

    /**
     * Crea la subclase correspondiente a partir de un arreglo asociativo de base de datos.
     *
     * @param array<string, mixed> $data Datos del movimiento indexados por nombre de columna.
     * @return self Instancia validada de {@see Ingreso} o {@see Gasto}.
     * @throws InvalidArgumentException Si el tipo o algún otro atributo del arreglo es inválido.
     */
    public static function fromArray(array $data): self
    {
        return self::crearDesdeTipo(
            tipo: (string) ($data['tipo'] ?? ''),
            idRubro: (int) ($data['id_rubro'] ?? 0),
            monto: (float) ($data['monto'] ?? 0),
            fecha: $data['fecha'] ?? null,
            descripcion: isset($data['descripcion']) ? (string) $data['descripcion'] : null,
            idMovimiento: isset($data['id_movimiento']) ? (int) $data['id_movimiento'] : null
        );
    }

    /**
     * Convierte la entidad a arreglo asociativo compatible con la tabla `movimientos`.
     *
     * @return array<string, mixed> Representación asociativa del movimiento.
     */
    public function toArray(): array
    {
        return [
            'id_movimiento' => $this->idMovimiento,
            'id_rubro'      => $this->idRubro,
            'tipo'          => $this->getTipo(),
            'monto'         => $this->monto,
            'fecha'         => $this->fecha->format('Y-m-d H:i:s'),
            'descripcion'   => $this->descripcion,
        ];
    }
}
