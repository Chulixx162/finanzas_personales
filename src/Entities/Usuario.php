<?php

declare(strict_types=1);

namespace App\Entities;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Entidad de dominio que representa un usuario del sistema financiero.
 *
 * Corresponde a la tabla `usuarios` en database/schema.sql.
 */
class Usuario
{
    private ?int $idUsuario = null;
    private string $nombre;
    private string $correo;
    private string $contrasena;
    private ?DateTimeImmutable $fechaRegistro = null;
    private ?float $presupuestoMensual = null;

    /**
     * Construye una instancia validada de Usuario.
     */
    public function __construct(
        string $nombre,
        string $correo,
        string $contrasena,
        ?float $presupuestoMensual = null,
        ?int $idUsuario = null,
        DateTimeInterface|string|null $fechaRegistro = null
    ) {
        $this->setIdUsuario($idUsuario);
        $this->setNombre($nombre);
        $this->setCorreo($correo);
        $this->setContrasena($contrasena);
        $this->setPresupuestoMensual($presupuestoMensual);
        $this->setFechaRegistro($fechaRegistro);
    }

    public function getIdUsuario(): ?int
    {
        return $this->idUsuario;
    }

    public function setIdUsuario(?int $idUsuario): void
    {
        $this->idUsuario = $idUsuario === null
            ? null
            : EntityValidator::validatePositiveInt($idUsuario, 'id_usuario');
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): void
    {
        $this->nombre = EntityValidator::validateRequiredString($nombre, 'nombre', 50);
    }

    public function getCorreo(): string
    {
        return $this->correo;
    }

    /**
     * Normaliza el correo (trim + minúsculas) y valida su formato y longitud (VARCHAR(100)).
     */
    public function setCorreo(string $correo): void
    {
        $normalized = mb_strtolower(
            EntityValidator::validateRequiredString($correo, 'correo', 100),
            'UTF-8'
        );

        if (filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('El correo electrónico no tiene un formato válido.');
        }

        $this->correo = $normalized;
    }

    public function getContrasena(): string
    {
        return $this->contrasena;
    }

    public function setContrasena(string $contrasena): void
    {
        if (trim($contrasena) === '') {
            throw new InvalidArgumentException('La contraseña no puede estar vacía.');
        }

        if (strlen($contrasena) > 255) {
            throw new InvalidArgumentException('La contraseña no puede exceder los 255 caracteres.');
        }

        $this->contrasena = $contrasena;
    }

    public function getFechaRegistro(): ?DateTimeImmutable
    {
        return $this->fechaRegistro;
    }

    public function setFechaRegistro(DateTimeInterface|string|null $fechaRegistro): void
    {
        $this->fechaRegistro = $fechaRegistro === null
            ? null
            : EntityValidator::parseDateTime($fechaRegistro, 'fecha_registro');
    }

    public function getPresupuestoMensual(): ?float
    {
        return $this->presupuestoMensual;
    }

    /**
     * Establece el presupuesto mensual (nullable, >= 0 según chk_usuarios_presupuesto).
     */
    public function setPresupuestoMensual(?float $presupuestoMensual): void
    {
        $this->presupuestoMensual = $presupuestoMensual === null
            ? null
            : EntityValidator::validateDecimal($presupuestoMensual, 'presupuesto_mensual', false);
    }

    /**
     * Crea una instancia a partir de un arreglo asociativo (ej. fila de base de datos).
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            nombre: (string) ($data['nombre'] ?? ''),
            correo: (string) ($data['correo'] ?? ''),
            contrasena: (string) ($data['contrasena'] ?? ''),
            presupuestoMensual: isset($data['presupuesto_mensual']) ? (float) $data['presupuesto_mensual'] : null,
            idUsuario: isset($data['id_usuario']) ? (int) $data['id_usuario'] : null,
            fechaRegistro: $data['fecha_registro'] ?? null
        );
    }

    /**
     * Convierte la entidad a arreglo asociativo compatible con la tabla `usuarios`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id_usuario'          => $this->idUsuario,
            'nombre'              => $this->nombre,
            'correo'              => $this->correo,
            'contrasena'          => $this->contrasena,
            'fecha_registro'      => $this->fechaRegistro?->format('Y-m-d H:i:s'),
            'presupuesto_mensual' => $this->presupuestoMensual,
        ];
    }
}
