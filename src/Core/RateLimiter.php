<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Limitador de tasa (rate limiter) ligero con ventana deslizante respaldado en archivos con bloqueo exclusivo.
 *
 * Permite mitigar fuerza bruta en autenticación e inundación de endpoints públicos (como el registro
 * de errores de cliente) sin requerir dependencias externas ni tablas adicionales.
 */
class RateLimiter
{
    /**
     * Directorio donde se almacenan los contadores temporales.
     *
     * @var string
     */
    private string $storageDir;

    /**
     * Inicializa el limitador con un directorio de almacenamiento temporal.
     *
     * @param string|null $storageDir Directorio opcional para almacenar archivos de conteo.
     */
    public function __construct(?string $storageDir = null)
    {
        $this->storageDir = $storageDir !== null && $storageDir !== ''
            ? rtrim($storageDir, '\\/')
            : rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'finanzas_ratelimit';
    }

    /**
     * Verifica si una clave superó el número máximo de intentos dentro de la ventana temporal.
     *
     * @param string   $key           Clave lógica del sujeto limitado (ej. login|correo|ip).
     * @param int      $maxAttempts   Número máximo de intentos permitidos en la ventana.
     * @param int      $windowSeconds Duración de la ventana deslizante en segundos.
     * @param int|null $now           Marca de tiempo Unix actual (opcional, útil en pruebas).
     * @return bool True si se alcanzó o superó el límite; false si aún se permiten intentos.
     */
    public function tooManyAttempts(string $key, int $maxAttempts, int $windowSeconds, ?int $now = null): bool
    {
        $currentTime = $now ?? time();
        $timestamps  = $this->readActiveTimestamps($key, $windowSeconds, $currentTime);

        return count($timestamps) >= $maxAttempts;
    }

    /**
     * Registra un intento dentro de la ventana deslizante y devuelve el total acumulado.
     *
     * @param string   $key           Clave lógica del sujeto limitado.
     * @param int      $windowSeconds Duración de la ventana deslizante en segundos.
     * @param int|null $now           Marca de tiempo Unix actual (opcional, útil en pruebas).
     * @return int Cantidad de intentos activos tras registrar el actual.
     */
    public function hit(string $key, int $windowSeconds, ?int $now = null): int
    {
        $currentTime = $now ?? time();
        $path        = $this->filePath($key);

        if (!$this->ensureStorageDir()) {
            return 0;
        }

        $handle = @fopen($path, 'c+b');
        if ($handle === false) {
            return 0;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return 0;
            }

            $timestamps   = $this->decodeTimestamps($handle, $windowSeconds, $currentTime);
            $timestamps[] = $currentTime;

            $this->writeTimestamps($handle, $timestamps);
            flock($handle, LOCK_UN);

            return count($timestamps);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Intenta consumir un cupo de forma atómica; devuelve false si ya se alcanzó el límite.
     *
     * @param string   $key           Clave lógica del sujeto limitado.
     * @param int      $maxAttempts   Número máximo de peticiones permitidas en la ventana.
     * @param int      $windowSeconds Duración de la ventana deslizante en segundos.
     * @param int|null $now           Marca de tiempo Unix actual (opcional, útil en pruebas).
     * @return bool True si la petición está permitida y se registró; false si fue bloqueada.
     */
    public function attempt(string $key, int $maxAttempts, int $windowSeconds, ?int $now = null): bool
    {
        $currentTime = $now ?? time();
        $path        = $this->filePath($key);

        if (!$this->ensureStorageDir()) {
            return true;
        }

        $handle = @fopen($path, 'c+b');
        if ($handle === false) {
            return true;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return true;
            }

            $timestamps = $this->decodeTimestamps($handle, $windowSeconds, $currentTime);

            if (count($timestamps) >= $maxAttempts) {
                $this->writeTimestamps($handle, $timestamps);
                flock($handle, LOCK_UN);

                return false;
            }

            $timestamps[] = $currentTime;
            $this->writeTimestamps($handle, $timestamps);
            flock($handle, LOCK_UN);

            return true;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Limpia el historial de intentos asociados a una clave (ej. tras un inicio de sesión exitoso).
     *
     * @param string $key Clave lógica del sujeto limitado.
     * @return void
     */
    public function clear(string $key): void
    {
        $path = $this->filePath($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Lee los timestamps vigentes para la clave sin registrar un nuevo intento.
     *
     * @param string $key           Clave lógica.
     * @param int    $windowSeconds Ventana en segundos.
     * @param int    $currentTime   Timestamp Unix actual.
     * @return array<int, int> Lista de marcas de tiempo activas.
     */
    private function readActiveTimestamps(string $key, int $windowSeconds, int $currentTime): array
    {
        $path = $this->filePath($key);
        if (!is_file($path)) {
            return [];
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        try {
            if (!flock($handle, LOCK_SH)) {
                return [];
            }

            $timestamps = $this->decodeTimestamps($handle, $windowSeconds, $currentTime);
            flock($handle, LOCK_UN);

            return $timestamps;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Lee y filtra los timestamps almacenados en un archivo abierto.
     *
     * @param resource $handle        Descriptor de archivo abierto.
     * @param int      $windowSeconds Ventana en segundos.
     * @param int      $currentTime   Timestamp Unix actual.
     * @return array<int, int> Marcas de tiempo dentro de la ventana vigente.
     */
    private function decodeTimestamps($handle, int $windowSeconds, int $currentTime): array
    {
        rewind($handle);
        $raw = stream_get_contents($handle);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $cutoff = $currentTime - $windowSeconds;
        $active = [];

        foreach ($decoded as $ts) {
            if (is_int($ts) && $ts > $cutoff) {
                $active[] = $ts;
            }
        }

        return $active;
    }

    /**
     * Sobrescribe el archivo abierto con la lista actualizada de timestamps.
     *
     * @param resource        $handle     Descriptor de archivo abierto en modo lectura/escritura.
     * @param array<int, int> $timestamps Lista de timestamps activos.
     * @return void
     */
    private function writeTimestamps($handle, array $timestamps): void
    {
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, (string) json_encode(array_values($timestamps)));
        fflush($handle);
    }

    /**
     * Garantiza la existencia del directorio de almacenamiento.
     *
     * @return bool True si el directorio existe o pudo crearse.
     */
    private function ensureStorageDir(): bool
    {
        return is_dir($this->storageDir) || @mkdir($this->storageDir, 0700, true) || is_dir($this->storageDir);
    }

    /**
     * Calcula la ruta determinista del archivo de conteo mediante hash SHA-256 de la clave.
     *
     * @param string $key Clave lógica.
     * @return string Ruta absoluta del archivo de estado.
     */
    private function filePath(string $key): string
    {
        return $this->storageDir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }
}
