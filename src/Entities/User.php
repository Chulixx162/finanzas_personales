<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Entidad de dominio que representa un usuario del sistema.
 */
class User
{
    /**
     * Construye una instancia de usuario con sus datos principales.
     *
     * @param int $id Identificador único del usuario.
     * @param string $name Nombre completo o visible del usuario.
     * @param string $email Correo electrónico del usuario.
     * @param float|null $monthlyBudget Presupuesto mensual asignado o null si no está configurado.
     */
    public function __construct(
        /**
         * Identificador único del usuario.
         *
         * @var int
         */
        private int $id,
        /**
         * Nombre del usuario.
         *
         * @var string
         */
        private string $name,
        /**
         * Correo electrónico del usuario.
         *
         * @var string
         */
        private string $email,
        /**
         * Presupuesto mensual configurado o null.
         *
         * @var float|null
         */
        private ?float $monthlyBudget = null
    ) {
    }

    /**
     * Obtiene el identificador único del usuario.
     *
     * @return int Identificador del usuario.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Obtiene el nombre del usuario.
     *
     * @return string Nombre del usuario.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Obtiene el correo electrónico del usuario.
     *
     * @return string Correo electrónico del usuario.
     */
    public function getEmail(): string
    {
        return $this->email;
    }

    /**
     * Obtiene el presupuesto mensual del usuario.
     *
     * @return float|null Presupuesto mensual o null si no tiene uno asignado.
     */
    public function getMonthlyBudget(): ?float
    {
        return $this->monthlyBudget;
    }

    /**
     * Crea una instancia de User a partir de una fila asociativa.
     *
     * @param array<string, mixed> $row Fila con claves `id_usuario`/`id`, `nombre`, `correo`/`email` y `presupuesto_mensual`.
     * @return self Nueva instancia de User.
     */
    public static function fromArray(array $row): self
    {
        return new self(
            (int) ($row['id_usuario'] ?? $row['id'] ?? 0),
            (string) ($row['nombre'] ?? ''),
            (string) ($row['correo'] ?? $row['email'] ?? ''),
            isset($row['presupuesto_mensual']) && $row['presupuesto_mensual'] !== null
                ? (float) $row['presupuesto_mensual']
                : null
        );
    }

    /**
     * Convierte la entidad a un arreglo asociativo compatible con la tabla `usuarios`.
     *
     * @return array{id_usuario: int, nombre: string, correo: string, presupuesto_mensual: ?float} Representación asociativa del usuario.
     */
    public function toArray(): array
    {
        return [
            'id_usuario'          => $this->id,
            'nombre'              => $this->name,
            'correo'              => $this->email,
            'presupuesto_mensual' => $this->monthlyBudget,
        ];
    }
}
