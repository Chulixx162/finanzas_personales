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
    public const TIPO_INGRESO = 'ingreso';
    public const TIPO_GASTO   = 'gasto';

    private ?int $idMovimiento = null;
    private int $idRubro;
    private float $monto;
    private DateTimeImmutable $fecha;
    private ?string $descripcion = null;

    /**
     * Construye un movimiento financiero validado.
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
     */
    abstract public function getTipo(): string;

    /**
     * Devuelve la etiqueta legible del tipo de movimiento.
     */
    abstract public function getEtiqueta(): string;

    /**
     * Devuelve +1 para ingresos o -1 para gastos.
     */
    abstract public function getSigno(): int;

    /**
     * Calcula el impacto neto del movimiento sobre el balance del usuario.
     */
    abstract public function calcularImpactoBalance(): float;

    public function getIdMovimiento(): ?int
    {
        return $this->idMovimiento;
    }

    public function setIdMovimiento(?int $idMovimiento): void
    {
        $this->idMovimiento = $idMovimiento === null
            ? null
            : EntityValidator::validatePositiveInt($idMovimiento, 'id_movimiento');
    }

    public function getIdRubro(): int
    {
        return $this->idRubro;
    }

    public function setIdRubro(int $idRubro): void
    {
        $this->idRubro = EntityValidator::validatePositiveInt($idRubro, 'id_rubro');
    }

    public function getMonto(): float
    {
        return $this->monto;
    }

    /**
     * Establece el monto del movimiento (> 0 según chk_movimientos_monto y triggers).
     */
    public function setMonto(float $monto): void
    {
        $this->monto = EntityValidator::validateDecimal($monto, 'monto', true);
    }

    public function getFecha(): DateTimeImmutable
    {
        return $this->fecha;
    }

    public function setFecha(DateTimeInterface|string $fecha): void
    {
        $this->fecha = EntityValidator::parseDateTime($fecha, 'fecha');
    }

    public function getDescripcion(): ?string
    {
        return $this->descripcion;
    }

    public function setDescripcion(?string $descripcion): void
    {
        $this->descripcion = EntityValidator::validateOptionalString($descripcion, 'descripcion', 255);
    }

    /**
     * Fábrica polimórfica que instancia Ingreso o Gasto según el tipo indicado.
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
     * @param array<string, mixed> $data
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
     * @return array<string, mixed>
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
