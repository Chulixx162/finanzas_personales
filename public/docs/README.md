# Documentación del proyecto

**Sistema de Gestión Financiera Personal y Presupuestos** · Programa ADSO · Ficha 3407799

Toda la documentación está escrita en Markdown (`.md`) para que se pueda leer en GitHub y desde la
aplicación (perfil → *Manuales y anexos*), resuelta mediante [`App\Services\DocumentCatalog`](../../src/Services/DocumentCatalog.php) y [`config/documents.php`](../../config/documents.php).

## Manuales

| Documento | Archivo | Contenido |
| --- | --- | --- |
| Manual de usuario | [user_manual.md](user_manual.md) | Guía paso a paso para usar la página. |
| Manual técnico | [technical_manual.md](technical_manual.md) | Estructura del proyecto, instalación y base de datos. |

## Anexos

| Documento | Archivo | Contenido |
| --- | --- | --- |
| PAC | [pac.md](pac.md) | Plan de Aseguramiento de Calidad del proyecto. |
| SRS | [srs.md](srs.md) | Especificación de requisitos de software. |
| MER | [mer.md](mer.md) | Modelo entidad-relación y diccionario de datos. |
| Arquitectura POO y UML | [poo_architecture.md](poo_architecture.md) · [PDF](poo_architecture.pdf) | Diagramas UML (clases, capas, flujo) y documentación técnica POO. |
| Log de errores y sugerencias | [error_log.md](error_log.md) | Registro de errores encontrados y mejoras propuestas. |
| Instrumentos de calidad | [quality_instruments.md](quality_instruments.md) | Formatos e instrumentos usados para verificar la calidad. |
| Video del equipo | `public/video/team_presentation.mp4` | Presentación en video del equipo de desarrollo. |

## Organización de la carpeta

```text
public/docs/
├── README.md              ← este índice
├── user_manual.md
├── technical_manual.md
├── pac.md
├── srs.md
├── mer.md
├── poo_architecture.md
├── poo_architecture.pdf
├── error_log.md
├── quality_instruments.md
└── img/
    ├── uml/               ← diagramas UML (clases, núcleo/capas y flujo)
    └── user_manual/       ← capturas del manual de usuario
```

> Los archivos `.docx` originales pueden conservarse como respaldo: el catálogo (`DocumentCatalog`)
> siempre prioriza el `.md` de cada documento y ofrece descarga directa en Word o PDF desde el visor.
