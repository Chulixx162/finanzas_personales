<?php
// config/documents.php
// Catálogo de manuales y anexos. Delega en App\Services\DocumentService
// manteniendo las funciones procedurales por compatibilidad.

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Services\DocumentCatalog;
use App\Services\DocumentService;

const CARPETA_DOCUMENTOS = __DIR__ . '/../public/docs/';
const EXTENSIONES_DOCUMENTO = DocumentCatalog::EXTENSIONS;
const CARPETA_VIDEOS = __DIR__ . '/../public/video/';

/**
 * Instancia compartida del servicio de documentos.
 */
function obtener_servicio_documentos(): DocumentService
{
    static $service = null;

    if ($service === null) {
        $service = new DocumentService(new DocumentCatalog(CARPETA_DOCUMENTOS, CARPETA_VIDEOS));
    }

    return $service;
}

/**
 * Instancia compartida del catálogo de documentos.
 */
function obtener_catalogo_documentos(): DocumentCatalog
{
    return obtener_servicio_documentos()->getCatalog();
}

/**
 * Grupos de documentos: clave => [título, descripción, nombre base del archivo,
 * carpeta opcional].
 */
function catalogo_documentos(): array
{
    return obtener_servicio_documentos()->all();
}

/**
 * Busca el archivo de un documento por su clave.
 * Devuelve ['ruta', 'archivo', 'extension'] o null si no existe.
 */
function buscar_documento(string $clave): ?array
{
    return obtener_servicio_documentos()->find($clave);
}

/**
 * Devuelve el título de un documento del catálogo por su clave ('' si no existe).
 */
function titulo_documento(string $clave): string
{
    return obtener_servicio_documentos()->title($clave);
}
