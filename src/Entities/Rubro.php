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
    /**
     * Identificador único del rubro (null si aún no ha sido persistido).
     *
     * @var int|null
     */
    private ?int $idRubro = null;

    /**
     * Identificador de la categoría a la que pertenece el rubro.
     *
     * @var int
     */
    private int $idCategoria;

    /**
     * Nombre descriptivo del rubro (máximo 50 caracteres).
     *
     * @var string
     */
    private string $nombre;

    /**
     * Monto proyectado o presupuestado para el rubro (>= 0).
     *
     * @var float
     */
    private float $montoProyectado;

    /**
     * Fecha de inicio del periodo de vigencia del rubro.
     *
     * @var DateTimeImmutable
     */
    private DateTimeImmutable $fechaInicio;

    /**
     * Fecha de finalización del periodo de vigencia del rubro.
     *
     * @var DateTimeImmutable
     */
    private DateTimeImmutable $fechaFin;

    /**
     * Construye una instancia validada de Rubro.
     *
     * @param int $idCategoria Identificador de la categoría padre.
     * @param string $nombre Nombre del rubro.
     * @param float $montoProyectado Monto proyectado (>= 0).
     * @param DateTimeInterface|string $fechaInicio Fecha de inicio del periodo.
     * @param DateTimeInterface|string $fechaFin Fecha de fin del periodo (>= fechaInicio).
     * @param int|null $idRubro Identificador existente o null para nuevo rubro.
     * @throws InvalidArgumentException Si algún campo o el rango de fechas es inválido.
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

    /**
     * Obtiene el identificador del rubro.
     *
     * @return int|null Identificador del rubro o null si no está persistido.
     */
    public function getIdRubro(): ?int
    {
        return $this->idRubro;
    }

    /**
     * Establece el identificador del rubro.
     *
     * @param int|null $idRubro Identificador positivo o null.
     * @return void
     * @throws InvalidArgumentException Si el identificador no es un entero positivo.
     */
    public function setIdRubro(?int $idRubro): void
    {
        $this->idRubro = $idRubro === null
            ? null
            : EntityValidator::validatePositiveInt($idRubro, 'id_rubro');
    }

    /**
     * Obtiene el identificador de la categoría asociada.
     *
     * @return int Identificador de la categoría.
     */
    public function getIdCategoria(): int
    {
        return $this->idCategoria;
    }

    /**
     * Establece el identificador de la categoría asociada.
     *
     * @param int $idCategoria Identificador positivo de la categoría.
     * @return void
     * @throws InvalidArgumentException Si el identificador de categoría no es positivo.
     */
    public function setIdCategoria(int $idCategoria): void
    {
        $this->idCategoria = EntityValidator::validatePositiveInt($idCategoria, 'id_categoria');
    }

    /**
     * Obtiene el nombre del rubro.
     *
     * @return string Nombre del rubro.
     */
    public function getNombre(): string
    {
        return $this->nombre;
    }

    /**
     * Establece el nombre del rubro.
     *
     * @param string $nombre Nombre obligatorio (máximo 50 caracteres).
     * @return void
     * @throws InvalidArgumentException Si el nombre está vacío o excede 50 caracteres.
     */
    public function setNombre(string $nombre): void
    {
        $this->nombre = EntityValidator::validateRequiredString($nombre, 'nombre', 50);
    }

    /**
     * Obtiene el monto proyectado del rubro.
     *
     * @return float Monto proyectado.
     */
    public function getMontoProyectado(): float
    {
        return $this->montoProyectado;
    }

    /**
     * Establece el monto proyectado (>= 0 según chk_rubros_monto).
     *
     * @param float $montoProyectado Monto decimal no negativo.
     * @return void
     * @throws InvalidArgumentException Si el monto es inválido, negativo o excede DECIMAL(12,2).
     */
    public function setMontoProyectado(float $montoProyectado): void
    {
        $this->montoProyectado = EntityValidator::validateDecimal($montoProyectado, 'monto_proyectado', false);
    }

    /**
     * Obtiene la fecha de inicio del rubro.
     *
     * @return DateTimeImmutable Fecha de inicio normalizada a medianoche.
     */
    public function getFechaInicio(): DateTimeImmutable
    {
        return $this->fechaInicio;
    }

    /**
     * Establece la fecha de inicio validando que no sea posterior a la fecha de fin actual.
     *
     * @param DateTimeInterface|string $fechaInicio Fecha de inicio del periodo.
     * @return void
     * @throws InvalidArgumentException Si la fecha es inválida o posterior a `fechaFin`.
     */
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

    /**
     * Obtiene la fecha de fin del rubro.
     *
     * @return DateTimeImmutable Fecha de fin normalizada a medianoche.
     */
    public function getFechaFin(): DateTimeImmutable
    {
        return $this->fechaFin;
    }

    /**
     * Establece la fecha de fin validando que no sea anterior a la fecha de inicio actual.
     *
     * @param DateTimeInterface|string $fechaFin Fecha de fin del periodo.
     * @return void
     * @throws InvalidArgumentException Si la fecha es inválida o anterior a `fechaInicio`.
     */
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
     *
     * @param DateTimeInterface|string $fechaInicio Fecha de inicio del periodo.
     * @param DateTimeInterface|string $fechaFin Fecha de fin del periodo.
     * @return void
     * @throws InvalidArgumentException Si alguna fecha es inválida o `fechaFin` es anterior a `fechaInicio`.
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
     * @param array<string, mixed> $data Datos del rubro indexados por nombre de columna.
     * @return self Nueva instancia validada de Rubro.
     * @throws InvalidArgumentException Si los datos del arreglo no superan la validación.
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
     * @return array<string, mixed> Representación asociativa del rubro.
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
