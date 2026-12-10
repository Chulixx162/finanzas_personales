<?php

declare(strict_types=1);

namespace App\Entities;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Entidad de dominio que representa un rubro presupuestado dentro de una categoría.
 *
 * Corresponde a la tabla `rubros` en database/schema.sql.
 */
class Rubro
{
    private ?int $idRubro = null;
    private int $idCategoria;
    private string $nombre;
    private float $montoProyectado;
    private DateTimeImmutable $fechaInicio;
    private DateTimeImmutable $fechaFin;

    /**
     * Construye una instancia validada de Rubro.
     */
    public function __construct(
        int $idCategoria,
        string $nombre,
        float $montoProyectado,
        DateTimeInterface|string $fechaInicio,
        DateTimeInterface|string $fechaFin,
        ?int $idRubro = null
    ) {
        $this->setIdRubro($idRubro);
        $this->setIdCategoria($idCategoria);
        $this->setNombre($nombre);
        $this->setMontoProyectado($montoProyectado);
        $this->setRangoFechas($fechaInicio, $fechaFin);
    }

    public function getIdRubro(): ?int
    {
        return $this->idRubro;
    }

    public function setIdRubro(?int $idRubro): void
    {
        $this->idRubro = $idRubro === null
            ? null
            : EntityValidator::validatePositiveInt($idRubro, 'id_rubro');
    }

    public function getIdCategoria(): int
    {
        return $this->idCategoria;
    }

    public function setIdCategoria(int $idCategoria): void
    {
        $this->idCategoria = EntityValidator::validatePositiveInt($idCategoria, 'id_categoria');
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): void
    {
        $this->nombre = EntityValidator::validateRequiredString($nombre, 'nombre', 50);
    }

    public function getMontoProyectado(): float
    {
        return $this->montoProyectado;
    }

    /**
     * Establece el monto proyectado (>= 0 según chk_rubros_monto).
     */
    public function setMontoProyectado(float $montoProyectado): void
    {
        $this->montoProyectado = EntityValidator::validateDecimal($montoProyectado, 'monto_proyectado', false);
    }

    public function getFechaInicio(): DateTimeImmutable
    {
        return $this->fechaInicio;
    }

    public function setFechaInicio(DateTimeInterface|string $fechaInicio): void
    {
        $parsed = EntityValidator::parseDateTime($fechaInicio, 'fecha_inicio', true);

        if (isset($this->fechaFin) && $this->fechaFin < $parsed) {
            throw new InvalidArgumentException(
                'La fecha_fin no puede ser anterior a fecha_inicio.'
            );
        }

        $this->fechaInicio = $parsed;
    }

    public function getFechaFin(): DateTimeImmutable
    {
        return $this->fechaFin;
    }

    public function setFechaFin(DateTimeInterface|string $fechaFin): void
    {
        $parsed = EntityValidator::parseDateTime($fechaFin, 'fecha_fin', true);

        if (isset($this->fechaInicio) && $parsed < $this->fechaInicio) {
            throw new InvalidArgumentException(
                'La fecha_fin no puede ser anterior a fecha_inicio.'
            );
        }

        $this->fechaFin = $parsed;
    }

    /**
     * Actualiza ambas fechas en conjunto validando la restricción chk_rubros_fechas (fecha_fin >= fecha_inicio).
     */
    public function setRangoFechas(DateTimeInterface|string $fechaInicio, DateTimeInterface|string $fechaFin): void
    {
        $inicio = EntityValidator::parseDateTime($fechaInicio, 'fecha_inicio', true);
        $fin    = EntityValidator::parseDateTime($fechaFin, 'fecha_fin', true);

        if ($fin < $inicio) {
            throw new InvalidArgumentException(
                'La fecha_fin no puede ser anterior a fecha_inicio.'
            );
        }

        $this->fechaInicio = $inicio;
        $this->fechaFin    = $fin;
    }

    /**
     * Crea una instancia a partir de un arreglo asociativo (ej. fila de base de datos).
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            idCategoria: (int) ($data['id_categoria'] ?? 0),
            nombre: (string) ($data['nombre'] ?? ''),
            montoProyectado: (float) ($data['monto_proyectado'] ?? 0),
            fechaInicio: (string) ($data['fecha_inicio'] ?? ''),
            fechaFin: (string) ($data['fecha_fin'] ?? ''),
            idRubro: isset($data['id_rubro']) ? (int) $data['id_rubro'] : null
        );
    }

    /**
     * Convierte la entidad a arreglo asociativo compatible con la tabla `rubros`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id_rubro'         => $this->idRubro,
            'id_categoria'     => $this->idCategoria,
            'nombre'           => $this->nombre,
            'monto_proyectado' => $this->montoProyectado,
            'fecha_inicio'     => $this->fechaInicio->format('Y-m-d'),
            'fecha_fin'        => $this->fechaFin->format('Y-m-d'),
        ];
    }
}
