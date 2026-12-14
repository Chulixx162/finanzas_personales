<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Servicio POO para listar, resolver y preparar la entrega segura de manuales y anexos.
 *
 * Orquesta la presentación de documentos en el perfil de usuario, resuelve modos
 * de entrega (visor Markdown, visualización inline o descarga) y parsea cabeceras HTTP Range.
 */
class DocumentService
{
    /**
     * Tipos MIME permitidos por extensión.
     *
     * @var array<string, string>
     */
    private const MIME_TYPES = [
        'md'   => 'text/markdown; charset=utf-8',
        'pdf'  => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'sql'  => 'text/plain; charset=utf-8',
        'jpeg' => 'image/jpeg',
        'mp4'  => 'video/mp4',
    ];

    /**
     * Extensiones que pueden visualizarse directamente en el navegador.
     *
     * @var array<int, string>
     */
    private const VIEWABLE_EXTENSIONS = ['md', 'pdf', 'sql', 'mp4'];

    /**
     * Extensiones que se entregan inline (no Markdown) cuando se solicita modo "ver".
     *
     * @var array<int, string>
     */
    private const INLINE_STREAM_EXTENSIONS = ['pdf', 'sql', 'mp4'];

    /**
     * Catálogo subyacente de documentos y anexos del proyecto.
     *
     * @var DocumentCatalog
     */
    private DocumentCatalog $catalog;

    /**
     * Inicializa el servicio de documentos con su catálogo.
     *
     * @param DocumentCatalog|null $catalog Catálogo de documentos (por defecto instancia nueva).
     */
    public function __construct(?DocumentCatalog $catalog = null)
    {
        $this->catalog = $catalog ?? new DocumentCatalog();
    }

    /**
     * Devuelve el catálogo subyacente de documentos.
     *
     * @return DocumentCatalog Instancia del catálogo documental.
     */
    public function getCatalog(): DocumentCatalog
    {
        return $this->catalog;
    }

    /**
     * Devuelve todos los grupos y documentos configurados.
     *
     * @return array<string, array<string, array{0: string, 1: string, 2: string, 3?: string}>> Catálogo agrupado por sección.
     */
    public function all(): array
    {
        return $this->catalog->all();
    }

    /**
     * Busca un documento del catálogo por su clave.
     *
     * @param string $key Clave identificadora del documento en el catálogo.
     * @return array{ruta: string, archivo: string, extension: string}|null Metadatos del archivo o null si no existe.
     */
    public function find(string $key): ?array
    {
        return $this->catalog->find($key);
    }

    /**
     * Devuelve el título legible de un documento del catálogo.
     *
     * @param string $key Clave identificadora del documento en el catálogo.
     * @return string Título descriptivo o cadena vacía si no existe.
     */
    public function title(string $key): string
    {
        return $this->catalog->title($key);
    }

    /**
     * Prepara los documentos del catálogo para la vista de perfil, con conteos totales.
     *
     * @return array{
     *     groups: array<string, array<int, array{
     *         clave: string,
     *         titulo: string,
     *         detalle: string,
     *         extension: string,
     *         disponible: bool,
     *         verse: bool,
     *         tamano: string
     *     }>>,
     *     total: int,
     *     available: int
     * } Listado agrupado de documentos con estado de disponibilidad y conteos.
     */
    public function listForProfile(): array
    {
        $groups    = [];
        $total     = 0;
        $available = 0;

        foreach ($this->catalog->all() as $group => $items) {
            $groups[$group] = [];

            foreach ($items as $key => $meta) {
                $title  = $meta[0];
                $detail = $meta[1];
                $doc    = $this->catalog->find($key);
                $isReady = $doc !== null;

                $total++;
                if ($isReady) {
                    $available++;
                }

                $groups[$group][] = [
                    'clave'      => $key,
                    'titulo'     => $title,
                    'detalle'    => $detail,
                    'extension'  => $doc ? strtoupper($doc['extension']) : '',
                    'disponible' => $isReady,
                    'verse'      => $doc !== null && in_array($doc['extension'], self::VIEWABLE_EXTENSIONS, true),
                    'tamano'     => $doc ? $this->formatReadableSize((int) filesize($doc['ruta'])) : '',
                ];
            }
        }

        return [
            'groups'    => $groups,
            'total'     => $total,
            'available' => $available,
        ];
    }

    /**
     * Resuelve cómo debe entregarse un documento (visor Markdown o descarga/stream directo).
     *
     * Valida que la clave no esté vacía y exista en el catálogo, normaliza el modo solicitado
     * ('ver', 'descargar', 'word', 'pdf') restringiendo exportaciones 'word'/'pdf' a Markdown
     * y determina Content-Type y Content-Disposition apropiados para la respuesta.
     *
     * @param string $key           Clave del documento solicitada por el usuario.
     * @param string $requestedMode Modo de entrega solicitado ('ver', 'descargar', 'word' o 'pdf').
     * @return array<string, mixed>|null Instrucción de entrega ('viewer' o 'stream') o null si el documento no existe.
     */
    public function resolveDelivery(string $key, string $requestedMode = 'ver'): ?array
    {
        if ($key === '') {
            return null;
        }

        $doc = $this->catalog->find($key);
        if ($doc === null) {
            return null;
        }

        $mode       = in_array($requestedMode, ['descargar', 'word', 'pdf'], true) ? $requestedMode : 'ver';
        $extension  = $doc['extension'];
        $isMarkdown = $extension === 'md';

        if (!$isMarkdown && in_array($mode, ['word', 'pdf'], true)) {
            $mode = 'descargar';
        }

        if ($isMarkdown && $mode !== 'descargar') {
            return [
                'action'       => 'viewer',
                'claveDoc'     => $key,
                'descargaAuto' => in_array($mode, ['word', 'pdf'], true) ? $mode : '',
                'tituloDoc'    => $this->catalog->title($key) ?: $doc['archivo'],
                'contenidoMd'  => (string) file_get_contents($doc['ruta']),
            ];
        }

        $canViewInline = in_array($extension, self::INLINE_STREAM_EXTENSIONS, true);
        $disposition   = ($mode === 'ver' && $canViewInline) ? 'inline' : 'attachment';

        return [
            'action'      => 'stream',
            'ruta'        => $doc['ruta'],
            'archivo'     => $doc['archivo'],
            'extension'   => $extension,
            'mimeType'    => self::MIME_TYPES[$extension] ?? 'application/octet-stream',
            'disposition' => $disposition,
            'size'        => (int) filesize($doc['ruta']),
        ];
    }

    /**
     * Parsea una cabecera HTTP Range (bytes=inicio-fin) para streaming de video MP4.
     *
     * Valida sintaxis 'bytes=start-end' (incluyendo rangos sufijo 'bytes=-N' y abiertos 'bytes=N-')
     * y verifica que el rango sea satisfacible respecto al tamaño total del archivo.
     *
     * @param string|null $rangeHeader Valor de la cabecera HTTP Range recibida.
     * @param int         $totalSize   Tamaño total del archivo en bytes.
     * @return array{valid: bool, start: int, end: int} Resultado del análisis y límites de byte inclusivos.
     */
    public function parseByteRange(?string $rangeHeader, int $totalSize): array
    {
        if ($totalSize <= 0 || $rangeHeader === null || $rangeHeader === '') {
            return ['valid' => true, 'start' => 0, 'end' => max(0, $totalSize - 1)];
        }

        if (!preg_match('/^bytes=(\d*)-(\d*)$/', $rangeHeader, $matches) || ($matches[1] === '' && $matches[2] === '')) {
            return ['valid' => true, 'start' => 0, 'end' => $totalSize - 1];
        }

        $start = 0;
        $end   = $totalSize - 1;

        if ($matches[1] === '') {
            $start = max(0, $totalSize - (int) $matches[2]);
        } else {
            $start = (int) $matches[1];
            if ($matches[2] !== '') {
                $end = min((int) $matches[2], $totalSize - 1);
            }
        }

        if ($start > $end || $start >= $totalSize) {
            return ['valid' => false, 'start' => $start, 'end' => $end];
        }

        return ['valid' => true, 'start' => $start, 'end' => $end];
    }

    /**
     * Formatea el tamaño de archivo en KB o MB legible.
     *
     * @param int $bytes Tamaño del archivo expresado en bytes.
     * @return string Tamaño formateado con unidad ('KB' o 'MB').
     */
    public function formatReadableSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
        }

        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
}
