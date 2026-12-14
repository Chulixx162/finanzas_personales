<?php

declare(strict_types=1);

namespace App\Entities;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Utilidad de validación compartida para las entidades del dominio financiero.
 *
 * Centraliza las reglas de tipos, longitudes y rangos alineadas con database/schema.sql.
 */
final class EntityValidator
{
    /**
     * Límite máximo permitido para columnas SQL de tipo DECIMAL(12,2).
     *
     * @var float
     */
    public const MAX_DECIMAL_12_2 = 9999999999.99;

    /**
     * Valida un identificador entero positivo (INT AUTO_INCREMENT / FK).
     *
     * @param int $value Valor entero a validar.
     * @param string $field Nombre del campo utilizado en mensajes de error.
     * @return int Entero positivo validado.
     * @throws InvalidArgumentException Si `$value` es menor o igual que cero.
     */
    public static function validatePositiveInt(int $value, string $field): int
    {
        if ($value <= 0) {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" debe ser un entero positivo mayor que cero.', $field)
            );
        }

        return $value;
    }

    /**
     * Valida una cadena obligatoria, aplicando trim y verificando longitud máxima.
     *
     * @param string $value Cadena de entrada a validar.
     * @param string $field Nombre del campo utilizado en mensajes de error.
     * @param int $maxLength Longitud máxima permitida en caracteres UTF-8.
     * @return string Cadena recortada y validada.
     * @throws InvalidArgumentException Si la cadena está vacía o supera `$maxLength`.
     */
    public static function validateRequiredString(string $value, string $field, int $maxLength): string
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" es obligatorio y no puede estar vacío.', $field)
            );
        }

        if (mb_strlen($trimmed, 'UTF-8') > $maxLength) {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" no puede exceder los %d caracteres.', $field, $maxLength)
            );
        }

        return $trimmed;
    }

    /**
     * Valida una cadena opcional (nullable); convierte cadenas vacías en null.
     *
     * @param string|null $value Cadena opcional de entrada.
     * @param string $field Nombre del campo utilizado en mensajes de error.
     * @param int $maxLength Longitud máxima permitida en caracteres UTF-8.
     * @return string|null Cadena recortada o null si es nula/vacía.
     * @throws InvalidArgumentException Si la cadena no nula supera `$maxLength`.
     */
    public static function validateOptionalString(?string $value, string $field, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (mb_strlen($trimmed, 'UTF-8') > $maxLength) {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" no puede exceder los %d caracteres.', $field, $maxLength)
            );
        }

        return $trimmed;
    }

    /**
     * Valida un valor monetario DECIMAL(12,2) según si debe ser >= 0 o > 0.
     *
     * @param float $value Monto numérico a validar.
     * @param string $field Nombre del campo utilizado en mensajes de error.
     * @param bool $strictlyPositive Indica si el monto debe ser estrictamente mayor que cero.
     * @return float Monto redondeado a dos decimales.
     * @throws InvalidArgumentException Si no es finito, incumple el signo requerido o excede `MAX_DECIMAL_12_2`.
     */
    public static function validateDecimal(float $value, string $field, bool $strictlyPositive = false): float
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" debe ser un número finito válido.', $field)
            );
        }

        $rounded = round($value, 2);

        if ($strictlyPositive && $rounded <= 0.0) {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" debe ser mayor que cero.', $field)
            );
        }

        if (!$strictlyPositive && $rounded < 0.0) {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" no puede ser negativo.', $field)
            );
        }

        if ($rounded > self::MAX_DECIMAL_12_2) {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" excede el límite máximo permitido (DECIMAL(12,2)).', $field)
            );
        }

        return $rounded;
    }

    /**
     * Convierte una fecha/hora (string o DateTimeInterface) en DateTimeImmutable.
     *
     * @param DateTimeInterface|string $value Fecha u hora de entrada.
     * @param string $field Nombre del campo utilizado en mensajes de error.
     * @param bool $dateOnly Indica si debe normalizarse la hora a `00:00:00`.
     * @return DateTimeImmutable Instancia inmutable de fecha y hora.
     * @throws InvalidArgumentException Si la cadena está vacía o tiene un formato de fecha inválido.
     */
    public static function parseDateTime(DateTimeInterface|string $value, string $field, bool $dateOnly = false): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $dateOnly ? $value->setTime(0, 0, 0) : $value;
        }

        if ($value instanceof DateTimeInterface) {
            $immutable = DateTimeImmutable::createFromInterface($value);

            return $dateOnly ? $immutable->setTime(0, 0, 0) : $immutable;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" debe contener una fecha válida.', $field)
            );
        }

        try {
            $parsed = new DateTimeImmutable($trimmed);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException(
                sprintf('El campo "%s" no tiene un formato de fecha válido: "%s".', $field, $trimmed),
                0,
                $e
            );
        }

        return $dateOnly ? $parsed->setTime(0, 0, 0) : $parsed;
    }
}
