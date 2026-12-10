<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Entidad de dominio que representa una categoría financiera de un usuario.
 *
 * Corresponde a la tabla `categorias` en database/schema.sql.
 */
class Categoria
{
    private ?int $idCategoria = null;
    private int $idUsuario;
    private string $nombre;
    private ?string $descripcion = null;

    /**
     * Construye una instancia validada de Categoria.
     */
    public function __construct(
        int $idUsuario,
        string $nombre,
        ?string $descripcion = null,
        ?int $idCategoria = null
    ) {
        $this->setIdCategoria($idCategoria);
        $this->setIdUsuario($idUsuario);
        $this->setNombre($nombre);
        $this->setDescripcion($descripcion);
    }

    public function getIdCategoria(): ?int
    {
        return $this->idCategoria;
    }

    public function setIdCategoria(?int $idCategoria): void
    {
        $this->idCategoria = $idCategoria === null
            ? null
            : EntityValidator::validatePositiveInt($idCategoria, 'id_categoria');
    }

    public function getIdUsuario(): int
    {
        return $this->idUsuario;
    }

    public function setIdUsuario(int $idUsuario): void
    {
        $this->idUsuario = EntityValidator::validatePositiveInt($idUsuario, 'id_usuario');
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): void
    {
        $this->nombre = EntityValidator::validateRequiredString($nombre, 'nombre', 50);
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
     * Crea una instancia a partir de un arreglo asociativo (ej. fila de base de datos).
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            idUsuario: (int) ($data['id_usuario'] ?? 0),
            nombre: (string) ($data['nombre'] ?? ''),
            descripcion: isset($data['descripcion']) ? (string) $data['descripcion'] : null,
            idCategoria: isset($data['id_categoria']) ? (int) $data['id_categoria'] : null
        );
    }

    /**
     * Convierte la entidad a arreglo asociativo compatible con la tabla `categorias`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id_categoria' => $this->idCategoria,
            'id_usuario'   => $this->idUsuario,
            'nombre'       => $this->nombre,
            'descripcion'  => $this->descripcion,
        ];
    }
}
