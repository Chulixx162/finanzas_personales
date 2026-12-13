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
    /**
     * Identificador único del usuario (null si aún no ha sido persistido).
     *
     * @var int|null
     */
    private ?int $idUsuario = null;

    /**
     * Nombre completo o visible del usuario (máximo 50 caracteres).
     *
     * @var string
     */
    private string $nombre;

    /**
     * Correo electrónico normalizado en minúsculas (máximo 100 caracteres).
     *
     * @var string
     */
    private string $correo;

    /**
     * Contraseña o hash de contraseña del usuario (máximo 255 caracteres).
     *
     * @var string
     */
    private string $contrasena;

    /**
     * Fecha y hora de registro del usuario o null si no se especifica.
     *
     * @var DateTimeImmutable|null
     */
    private ?DateTimeImmutable $fechaRegistro = null;

    /**
     * Presupuesto mensual configurado por el usuario (>= 0) o null.
     *
     * @var float|null
     */
    private ?float $presupuestoMensual = null;

    /**
     * Construye una instancia validada de Usuario.
     *
     * @param string $nombre Nombre del usuario.
     * @param string $correo Correo electrónico del usuario.
     * @param string $contrasena Contraseña o hash de contraseña.
     * @param float|null $presupuestoMensual Presupuesto mensual opcional (>= 0).
     * @param int|null $idUsuario Identificador existente o null para nuevo usuario.
     * @param DateTimeInterface|string|null $fechaRegistro Fecha de registro opcional.
     * @throws InvalidArgumentException Si algún atributo incumple las reglas de validación.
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

    /**
     * Obtiene el identificador único del usuario.
     *
     * @return int|null Identificador del usuario o null si no está persistido.
     */
    public function getIdUsuario(): ?int
    {
        return $this->idUsuario;
    }

    /**
     * Establece el identificador único del usuario.
     *
     * @param int|null $idUsuario Identificador positivo o null.
     * @return void
     * @throws InvalidArgumentException Si el identificador no es un entero positivo.
     */
    public function setIdUsuario(?int $idUsuario): void
    {
        $this->idUsuario = $idUsuario === null
            ? null
            : EntityValidator::validatePositiveInt($idUsuario, 'id_usuario');
    }

    /**
     * Obtiene el nombre del usuario.
     *
     * @return string Nombre del usuario.
     */
    public function getNombre(): string
    {
        return $this->nombre;
    }

    /**
     * Establece el nombre del usuario.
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
     * Obtiene el correo electrónico normalizado del usuario.
     *
     * @return string Correo electrónico en minúsculas.
     */
    public function getCorreo(): string
    {
        return $this->correo;
    }

    /**
     * Normaliza el correo (trim + minúsculas) y valida su formato y longitud (VARCHAR(100)).
     *
     * @param string $correo Dirección de correo electrónico.
     * @return void
     * @throws InvalidArgumentException Si está vacío, excede 100 caracteres o tiene formato inválido.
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

    /**
     * Obtiene la contraseña o hash almacenado del usuario.
     *
     * @return string Contraseña o hash.
     */
    public function getContrasena(): string
    {
        return $this->contrasena;
    }

    /**
     * Establece la contraseña o hash validando que no esté vacía ni exceda 255 caracteres.
     *
     * @param string $contrasena Contraseña en texto o hash bcrypt/argon2.
     * @return void
     * @throws InvalidArgumentException Si la contraseña está vacía o excede 255 caracteres.
     */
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

    /**
     * Obtiene la fecha de registro del usuario.
     *
     * @return DateTimeImmutable|null Fecha de registro o null.
     */
    public function getFechaRegistro(): ?DateTimeImmutable
    {
        return $this->fechaRegistro;
    }

    /**
     * Establece la fecha de registro del usuario.
     *
     * @param DateTimeInterface|string|null $fechaRegistro Fecha de registro o null.
     * @return void
     * @throws InvalidArgumentException Si la fecha no tiene un formato válido.
     */
    public function setFechaRegistro(DateTimeInterface|string|null $fechaRegistro): void
    {
        $this->fechaRegistro = $fechaRegistro === null
            ? null
            : EntityValidator::parseDateTime($fechaRegistro, 'fecha_registro');
    }

    /**
     * Obtiene el presupuesto mensual del usuario.
     *
     * @return float|null Presupuesto mensual o null.
     */
    public function getPresupuestoMensual(): ?float
    {
        return $this->presupuestoMensual;
    }

    /**
     * Establece el presupuesto mensual (nullable, >= 0 según chk_usuarios_presupuesto).
     *
     * @param float|null $presupuestoMensual Monto decimal no negativo o null.
     * @return void
     * @throws InvalidArgumentException Si el monto es inválido, negativo o excede DECIMAL(12,2).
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
     * @param array<string, mixed> $data Datos del usuario indexados por nombre de columna.
     * @return self Nueva instancia validada de Usuario.
     * @throws InvalidArgumentException Si los datos del arreglo no superan la validación.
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
     * @return array<string, mixed> Representación asociativa del usuario.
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
