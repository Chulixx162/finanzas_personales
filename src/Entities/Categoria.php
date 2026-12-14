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
    /**
     * Identificador único de la categoría (null si aún no ha sido persistida).
     *
     * @var int|null
     */
    private ?int $idCategoria = null;

    /**
     * Identificador del usuario propietario de la categoría.
     *
     * @var int
     */
    private int $idUsuario;

    /**
     * Nombre de la categoría (máximo 50 caracteres).
     *
     * @var string
     */
    private string $nombre;

    /**
     * Descripción opcional de la categoría (máximo 255 caracteres).
     *
     * @var string|null
     */
    private ?string $descripcion = null;

    /**
     * Construye una instancia validada de Categoria.
     *
     * @param int $idUsuario Identificador del usuario propietario.
     * @param string $nombre Nombre de la categoría.
     * @param string|null $descripcion Descripción opcional de la categoría.
     * @param int|null $idCategoria Identificador único existente o null para nueva categoría.
     * @throws \InvalidArgumentException Si algún atributo incumple las reglas de validación.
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

    /**
     * Obtiene el identificador de la categoría.
     *
     * @return int|null Identificador de la categoría o null si no está persistida.
     */
    public function getIdCategoria(): ?int
    {
        return $this->idCategoria;
    }

    /**
     * Establece el identificador de la categoría.
     *
     * @param int|null $idCategoria Identificador positivo o null.
     * @return void
     * @throws \InvalidArgumentException Si el identificador no es un entero positivo.
     */
    public function setIdCategoria(?int $idCategoria): void
    {
        $this->idCategoria = $idCategoria === null
            ? null
            : EntityValidator::validatePositiveInt($idCategoria, 'id_categoria');
    }

    /**
     * Obtiene el identificador del usuario propietario.
     *
     * @return int Identificador del usuario.
     */
    public function getIdUsuario(): int
    {
        return $this->idUsuario;
    }

    /**
     * Establece el identificador del usuario propietario.
     *
     * @param int $idUsuario Identificador positivo del usuario.
     * @return void
     * @throws \InvalidArgumentException Si el identificador de usuario no es positivo.
     */
    public function setIdUsuario(int $idUsuario): void
    {
        $this->idUsuario = EntityValidator::validatePositiveInt($idUsuario, 'id_usuario');
    }

    /**
     * Obtiene el nombre de la categoría.
     *
     * @return string Nombre normalizado de la categoría.
     */
    public function getNombre(): string
    {
        return $this->nombre;
    }

    /**
     * Establece el nombre de la categoría.
     *
     * @param string $nombre Nombre obligatorio (máximo 50 caracteres).
     * @return void
     * @throws \InvalidArgumentException Si el nombre está vacío o excede 50 caracteres.
     */
    public function setNombre(string $nombre): void
    {
        $this->nombre = EntityValidator::validateRequiredString($nombre, 'nombre', 50);
    }

    /**
     * Obtiene la descripción opcional de la categoría.
     *
     * @return string|null Descripción de la categoría o null.
     */
    public function getDescripcion(): ?string
    {
        return $this->descripcion;
    }

    /**
     * Establece la descripción opcional de la categoría.
     *
     * @param string|null $descripcion Descripción opcional (máximo 255 caracteres).
     * @return void
     * @throws \InvalidArgumentException Si la descripción excede 255 caracteres.
     */
    public function setDescripcion(?string $descripcion): void
    {
        $this->descripcion = EntityValidator::validateOptionalString($descripcion, 'descripcion', 255);
    }

    /**
     * Crea una instancia a partir de un arreglo asociativo (ej. fila de base de datos).
     *
     * @param array<string, mixed> $data Datos de la categoría indexados por nombre de columna.
     * @return self Nueva instancia validada de Categoria.
     * @throws \InvalidArgumentException Si los datos del arreglo no superan la validación.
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
     * @return array<string, mixed> Representación asociativa de la categoría.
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
