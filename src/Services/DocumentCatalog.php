<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Catálogo orientado a objetos de manuales y anexos del proyecto.
 */
class DocumentCatalog
{
    /**
     * Orden de prioridad al resolver archivos por nombre base.
     */
    public const EXTENSIONS = ['md', 'pdf', 'docx', 'xlsx', 'sql', 'jpeg', 'mp4'];

    private string $docsDir;
    private string $videosDir;

    public function __construct(?string $docsDir = null, ?string $videosDir = null)
    {
        $root = dirname(__DIR__, 2);

        $this->docsDir   = rtrim($docsDir ?? ($root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'docs'), '\\/') . DIRECTORY_SEPARATOR;
        $this->videosDir = rtrim($videosDir ?? ($root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'video'), '\\/') . DIRECTORY_SEPARATOR;
    }

    /**
     * Devuelve los grupos y documentos registrados en el catálogo.
     *
     * @return array<string, array<string, array{0: string, 1: string, 2: string, 3?: string}>>
     */
    public function all(): array
    {
        return [
            'Manuales' => [
                'user_manual' => [
                    'Manual de usuario',
                    'Guía paso a paso para usar la página.',
                    'user_manual',
                ],
                'technical_manual' => [
                    'Manual técnico',
                    'Estructura del proyecto, instalación y base de datos.',
                    'technical_manual',
                ],
            ],
            'Anexos' => [
                'pac' => [
                    'PAC',
                    'Plan de Aseguramiento de Calidad del proyecto.',
                    'pac',
                ],
                'srs' => [
                    'SRS',
                    'Especificación de requisitos de software.',
                    'srs',
                ],
                'mer' => [
                    'MER',
                    'Modelo entidad-relación y diccionario de datos.',
                    'mer',
                ],
                'poo_architecture' => [
                    'Arquitectura POO y Diagramas UML',
                    'Diagramas de clases UML, arquitectura por capas y flujo de peticiones POO.',
                    'poo_architecture',
                ],
                'error_log' => [
                    'Log de errores y sugerencias',
                    'Registro de errores encontrados y mejoras propuestas.',
                    'error_log',
                ],
                'quality_instruments' => [
                    'Instrumentos de calidad',
                    'Formatos e instrumentos usados para verificar la calidad.',
                    'quality_instruments',
                ],
                'team_presentation' => [
                    'Video del equipo',
                    'Presentación en video del equipo de desarrollo.',
                    'team_presentation',
                    'video',
                ],
            ],
        ];
    }

    /**
     * Busca el archivo físico de un documento por su clave en el catálogo.
     *
     * @return array{ruta: string, archivo: string, extension: string}|null
     */
    public function find(string $key): ?array
    {
        foreach ($this->all() as $items) {
            if (!isset($items[$key])) {
                continue;
            }

            $base   = $items[$key][2];
            $folder = (($items[$key][3] ?? '') === 'video') ? $this->videosDir : $this->docsDir;

            foreach (self::EXTENSIONS as $extension) {
                $path = $folder . $base . '.' . $extension;

                if (is_file($path)) {
                    return [
                        'ruta'      => $path,
                        'archivo'   => $base . '.' . $extension,
                        'extension' => $extension,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Devuelve el título legible de un documento o cadena vacía si no existe.
     */
    public function title(string $key): string
    {
        foreach ($this->all() as $items) {
            if (isset($items[$key])) {
                return $items[$key][0];
            }
        }

        return '';
    }

    /**
     * Indica si el documento existe físicamente en disco.
     */
    public function exists(string $key): bool
    {
        return $this->find($key) !== null;
    }
}
