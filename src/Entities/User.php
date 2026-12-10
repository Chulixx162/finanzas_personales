<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Entidad de dominio que representa un usuario del sistema.
 */
class User
{
    public function __construct(
        private int $id,
        private string $name,
        private string $email,
        private ?float $monthlyBudget = null
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getMonthlyBudget(): ?float
    {
        return $this->monthlyBudget;
    }

    /**
     * @param array<string, mixed> $row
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
     * @return array{id_usuario: int, nombre: string, correo: string, presupuesto_mensual: ?float}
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
