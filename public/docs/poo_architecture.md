# Arquitectura Orientada a Objetos (POO) y Diagramas UML
## Sistema de Gestión Financiera Personal y Presupuestos

**Programa:** Análisis y Desarrollo de Software (ADSO) — SENA · Ficha 3407799  
**Versión:** 2.0 (Arquitectura POO · PSR-4 · PDO)  
**Anexo descargable:** [`poo_architecture.pdf`](poo_architecture.pdf) · **Diagramas PNG:** [`img/uml/`](img/uml/)

---

## 1. Visión general de la arquitectura POO

El proyecto **Finanzas Personales** migró de una arquitectura MVC procedural con `mysqli` hacia una **arquitectura Orientada a Objetos (POO) por capas** bajo el espacio de nombres raíz **`App\`** (cargado automáticamente mediante **Composer PSR-4** en `composer.json` y `bootstrap.php`).

La aplicación organiza **48 clases PHP 8.3** (`declare(strict_types=1)`) distribuidas en cinco capas bien delimitadas:

| Capa | Namespace | Carpeta | Clases | Responsabilidad principal |
| :--- | :--- | :--- | :---: | :--- |
| **Núcleo** | `App\Core` | `src/Core/` | 7 | Infraestructura transversal: conexión PDO Singleton, sesión segura, autenticación, CSRF, enrutador, configuración y controlador base. |
| **Entidades** | `App\Entities` | `src/Entities/` | 8 | Objetos de dominio validados (`Usuario`, `Categoria`, `Rubro`, `Movimiento`, `Ingreso`, `Gasto`, `HistorialPresupuesto`) y validador estricto (`EntityValidator`). |
| **Modelos** | `App\Models` | `src/Models/` | 10 | Acceso a datos PDO heredado de `BaseModel`, consultas preparadas y ejecución centralizada de procedimientos almacenados (`CALL sp_...`). |
| **Servicios** | `App\Services` | `src/Services/` | 11 | Reglas de negocio, cálculo de cupo presupuestal, correos SMTP (`PHPMailer`), catálogo/entrega de documentos, analítica y exportación CSV/PDF. |
| **Controladores** | `App\Controllers` | `src/Controllers/` | 12 | Recepción de peticiones HTTP, validación de sesión/CSRF, orquestación de servicios/modelos y preparación de respuestas HTML, JSON o redirecciones. |

---

## 2. Diagrama de Clases UML — Entidades del Dominio Financiero

Las entidades en `src/Entities/` reflejan directamente el Modelo Entidad-Relación de 6 tablas definido en `database/schema.sql`, garantizando encapsulamiento, validación de tipos/longitudes en cada *setter* y comportamiento polimórfico entre ingresos y gastos.

![Diagrama de Clases UML — Entidades del Dominio Financiero](img/uml/diagrama_clases_entidades.png)

### Código fuente UML (Mermaid)

```mermaid
classDiagram
    class Usuario {
        -?int idUsuario
        -string nombre
        -string correo
        -string contrasena
        -?DateTimeImmutable fechaRegistro
        -?float presupuestoMensual
        +getIdUsuario() ?int
        +getNombre() string
        +getCorreo() string
        +getContrasena() string
        +getPresupuestoMensual() ?float
        +fromArray(array data)$ self
        +toArray() array
    }

    class Categoria {
        -?int idCategoria
        -int idUsuario
        -string nombre
        -?string descripcion
        +getIdCategoria() ?int
        +getIdUsuario() int
        +getNombre() string
        +getDescripcion() ?string
        +fromArray(array data)$ self
        +toArray() array
    }

    class Rubro {
        -?int idRubro
        -int idCategoria
        -string nombre
        -float montoProyectado
        -DateTimeImmutable fechaInicio
        -DateTimeImmutable fechaFin
        +setRangoFechas(inicio, fin) void
        +fromArray(array data)$ self
        +toArray() array
    }

    class Movimiento {
        <<abstract>>
        +string TIPO_INGRESO = "ingreso"
        +string TIPO_GASTO = "gasto"
        -?int idMovimiento
        -int idRubro
        -float monto
        -DateTimeImmutable fecha
        -?string descripcion
        +getTipo()* string
        +getEtiqueta()* string
        +getSigno()* int
        +calcularImpactoBalance()* float
        +crearDesdeTipo(tipo, ...)$ self
        +fromArray(array data)$ self
        +toArray() array
    }

    class Ingreso {
        +getTipo() string
        +getEtiqueta() string
        +getSigno() int
        +calcularImpactoBalance() float
    }

    class Gasto {
        +getTipo() string
        +getEtiqueta() string
        +getSigno() int
        +calcularImpactoBalance() float
    }

    class HistorialPresupuesto {
        -?int idHistorial
        -int idUsuario
        -float presupuestoAnterior
        -float presupuestoNuevo
        -DateTimeImmutable fechaCambio
        +getDiferencia() float
        +esIncremento() bool
        +esReduccion() bool
        +sinCambio() bool
        +fromArray(array data)$ self
        +toArray() array
    }

    class EntityValidator {
        <<final>>
        +float MAX_DECIMAL_12_2 = 9999999999.99
        +validatePositiveInt(value, field)$ int
        +validateRequiredString(value, field, max)$ string
        +validateOptionalString(value, field, max)$ ?string
        +validateDecimal(value, field, positive)$ float
        +parseDateTime(value, field, dateOnly)$ DateTimeImmutable
    }

    Usuario "1" *-- "0..*" Categoria : posee
    Usuario "1" *-- "0..*" HistorialPresupuesto : registra
    Categoria "1" *-- "0..*" Rubro : agrupa
    Rubro "1" *-- "0..*" Movimiento : contiene
    Movimiento <|-- Ingreso : extends
    Movimiento <|-- Gasto : extends
    Usuario ..> EntityValidator : uses
    Categoria ..> EntityValidator : uses
    Rubro ..> EntityValidator : uses
    Movimiento ..> EntityValidator : uses
    HistorialPresupuesto ..> EntityValidator : uses
```

### Detalle de clases de dominio (`App\Entities`)

| Clase | Tipo | Responsabilidad y reglas clave |
| :--- | :--- | :--- |
| **`Usuario`** | Concreta | Modela `usuarios`. Normaliza el correo a minúsculas, valida formato RFC (`FILTER_VALIDATE_EMAIL`), longitud de nombre (máx. 50), hash de contraseña (máx. 255) y presupuesto `>= 0`. |
| **`Categoria`** | Concreta | Modela `categorias`. Valida `id_usuario` positivo, nombre obligatorio (máx. 50) y descripción opcional (máx. 255). |
| **`Rubro`** | Concreta | Modela `rubros`. Valida `monto_proyectado >= 0`, fechas `DateTimeImmutable` y regla `fecha_fin >= fecha_inicio` mediante `setRangoFechas()`. |
| **`Movimiento`** | **Abstracta** | Modela `movimientos`. Define el contrato polimórfico (`getTipo()`, `getEtiqueta()`, `getSigno()`, `calcularImpactoBalance()`) y los métodos fábrica `crearDesdeTipo()` y `fromArray()`. |
| **`Ingreso`** | Subclase de `Movimiento` | Representa un ingreso financiero: signo `+1`, impacto positivo en balance (`+$this->getMonto()`). |
| **`Gasto`** | Subclase de `Movimiento` | Representa un gasto financiero: signo `-1`, impacto negativo en balance (`-$this->getMonto()`). |
| **`HistorialPresupuesto`** | Concreta | Modela `historial_presupuesto`. Calcula `getDiferencia()`, `esIncremento()`, `esReduccion()` y `sinCambio()`. |
| **`EntityValidator`** | **Final** | Centraliza las validaciones de dominio alineadas con MySQL (`DECIMAL(12,2)`, enteros positivos, longitudes UTF-8 y parseo de fechas). |

---

## 3. Diagrama de Clases UML — Núcleo, Modelos, Servicios y Controladores

Este diagrama documenta las **40 clases de aplicación e infraestructura** que soportan el ciclo de vida completo del sistema, destacando la herencia unificada de `BaseModel`, la instancia compartida de `Database` y la inyección de dependencias entre controladores, servicios y modelos.

![Diagrama de Clases UML — Núcleo, Modelos, Servicios y Controladores](img/uml/diagrama_clases_nucleo_capas.png)

### 3.1 Capa de Núcleo (`App\Core` — 7 clases)

| Clase | Patrón / Naturaleza | Métodos principales | Responsabilidad |
| :--- | :--- | :--- | :--- |
| **`App`** | Utilidad estática | `basePath()`, `env()` | Resuelve la ruta raíz del proyecto y lee variables de entorno cargadas desde `.env`. |
| **`Database`** | **Singleton** + DI | `getInstance()`, `resetInstance()`, `getConnection()`, `isConnected()`, `beginTransaction()`, `commit()`, `rollback()`, `close()` | Encapsula la única conexión **PDO** a MySQL (`utf8mb4`, `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES = false`), respetando prioridad Docker > `.env` > valor por defecto. |
| **`Session`** | Utilidad estática | `start()`, `isActive()`, `regenerate()`, `get()`, `set()`, `has()`, `remove()`, `touchActivity()`, `remainingSeconds()`, `expireIfInactive()`, `sendPrivateHeaders()`, `destroy()` | Configura cookies seguras (`HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS), controla expiración por inactividad (`INACTIVITY_TIMEOUT = 1800` s / `RNF-05`) y envía cabeceras `no-store`. |
| **`Auth`** | Utilidad estática | `login()`, `logout()`, `check()`, `id()`, `user()`, `consumeExpiredFlag()`, `restoreRememberedSession()`, `requireAuth()` | Gestiona autenticación en sesión, regenera ID en login, protege rutas privadas y restaura la sesión con cookie `recordarme` (respetando `RNF-05`). |
| **`Csrf`** | Utilidad estática | `token()`, `validate()`, `regenerate()`, `inputField()` | Genera tokens aleatorios de 64 caracteres hexadecimales y valida en tiempo constante (`hash_equals`) contra ataques CSRF. |
| **`Controller`** | **Abstracta** | `render()`, `renderToString()`, `redirect()`, `json()`, `requireAuth()`, `verifyCsrf()`, `isPost()`, `input()` | Provee utilidades comunes de renderizado de vistas, respuestas JSON, redirecciones y validación CSRF a controladores hijos. |
| **`Router`** | Despachador HTTP | `get()`, `post()`, `put()`, `delete()`, `add()`, `setNotFound()`, `dispatch()`, `routes()` | Enruta URLs declaradas en `config/routes.php` (`/`, `/terminos`, `/privacidad`) hacia controladores `[Clase::class, 'metodo']` o *callables*. |

### 3.2 Capa de Modelos (`App\Models` — 10 clases)

Todos los modelos de acceso a datos heredan de **`BaseModel`**, reutilizando la misma conexión PDO de `Database::getInstance()` y los métodos centralizados `query()`, `queryOne()`, `queryScalar()`, `execute()`, `executeAffected()`, `callProcedure()`, `callProcedureOne()`, `callProcedureExecute()`, `clearPendingResults()`, `transaction()` y `logError()`.

| Modelo | Herencia | Procedimientos almacenados / Tablas que consulta |
| :--- | :--- | :--- |
| **`BaseModel`** *(abstracta)* | — | Encapsula `Database` y `PDO`, valida nombres `sp_*`, enlaza tipos PDO nativos, drena cursores múltiples tras `CALL` y registra excepciones en `ManejadorErrores`. |
| **`UserModel`** | `extends BaseModel` | `sp_obtener_usuario_por_id`, `sp_obtener_usuario_por_email`, `sp_obtener_credenciales_usuario`, `sp_correo_en_uso`, `sp_registrar_usuario`, `sp_actualizar_usuario`, `sp_eliminar_usuario`. |
| **`PasswordResetModel`** | `extends BaseModel` | `sp_crear_token_recuperacion`, `sp_validar_token_recuperacion`, `sp_restablecer_contrasena`. Valida formato SHA-256/64 hex. |
| **`ProfileModel`** | `extends BaseModel` | `sp_obtener_usuario_por_id`, `sp_obtener_credenciales_usuario`, `sp_actualizar_usuario`, `sp_eliminar_usuario`. |
| **`CategoryModel`** | `extends BaseModel` | Tabla `categorias` + `sp_categoria_nombre_existe`, `sp_contar_relaciones_categoria`. |
| **`RubroModel`** | `extends BaseModel` | Tablas `rubros`, `categorias`, `movimientos`, `usuarios` (CRUD con verificación de pertenencia y cupo crudo). |
| **`TransactionModel`** | `extends BaseModel` | Tablas `movimientos`, `rubros`, `categorias`, `usuarios`. Instancia `Ingreso`/`Gasto`, resume totales polimórficamente (`summarize()`) y evalúa alertas de presupuesto (`80%` / `100%`). |
| **`BudgetHistoryModel`** | `extends BaseModel` | `sp_actualizar_presupuesto` + tablas `usuarios`, `historial_presupuesto`, `rubros`, `categorias`, `movimientos` (historial, uso mensual, cupo máximo y exportación). |
| **`DashboardModel`** | `extends BaseModel` | `sp_dashboard_resumen`, `sp_dashboard_balance_mensual`, `sp_dashboard_gastos_categoria`, `sp_dashboard_presupuesto_categoria` + consultas de movimientos recientes. |
| **`CategoryReportModel`** | `extends BaseModel` | `sp_reporte_por_categoria`, `sp_reporte_totales_periodo` + presupuesto y movimientos para exportación. |

### 3.3 Capa de Servicios (`App\Services` — 11 clases)

| Servicio | Dependencias inyectadas | Responsabilidad principal |
| :--- | :--- | :--- |
| **`AuthService`** | `UserModel`, `?MailService` | Registro (correo normalizado + correo de bienvenida), login (instancia `Usuario`), logout, estado/keepalive de sesión y firma/verificación HMAC-SHA256 de cookies `recordarme`. |
| **`PasswordResetService`** | `UserModel`, `PasswordResetModel`, `?MailService` | Solicitud de recuperación sin revelar correos inexistentes, validación de tokens y restablecimiento seguro con rotación de sesión/CSRF. |
| **`MailService`** | `PHPMailer` (vendor) | Configura SMTP desde `.env` y envía correos de bienvenida y recuperación usando plantillas HTML y texto plano en `views/emails/`. |
| **`CategoryService`** | `CategoryModel` | Reglas de validación de nombre/descripción, detección de duplicados y protección ante eliminación de categorías con rubros o movimientos. |
| **`RubroService`** | `RubroModel`, `RubroQuotaService` | Orquesta el CRUD de rubros y bloquea la creación cuando el usuario ya alcanzó el 100 % de su cupo presupuestal mensual. |
| **`RubroQuotaService`** | `RubroModel` | Calcula el cupo disponible por mes, el máximo asignado en cualquier mes vigente, el estado porcentual y el JSON de cupo para el frontend. |
| **`BudgetHistoryService`** | `BudgetHistoryModel` | Valida cambios de presupuesto (impidiendo bajar por debajo del cupo ya comprometido en rubros), arma el reporte mensual y genera CSV UTF-8 con BOM. |
| **`DashboardService`** | `DashboardModel` | Calcula saldo (`presupuesto + ingresos - gastos`) y construye las 3 series JSON consumidas por **Chart.js** (6 meses, categorías y presupuesto vs gasto). |
| **`CategoryReportService`** | `CategoryReportModel` | Resuelve los 6 periodos de reporte, agrupa porcentajes/colores, ejecuta verificación contable al centavo (`toCents()`) y genera CSV de categorías y movimientos. |
| **`DocumentCatalog`** | Rutas `public/docs/` y `public/video/` | Catálogo central de manuales y anexos del proyecto con resolución prioritaria por extensión (`md`, `pdf`, `docx`, `xlsx`, `sql`, `jpeg`, `mp4`). |
| **`DocumentService`** | `DocumentCatalog` | Lista documentos disponibles para el perfil, decide visor Markdown vs descarga/stream directo y parsea cabeceras `HTTP Range` para video MP4 (`206 Partial Content`). |

### 3.4 Capa de Controladores (`App\Controllers` — 12 clases)

- **Subclases directas de `App\Core\Controller` (6):**
  - `ProfileController` (edición de perfil, cambio de contraseña, eliminación de cuenta y listado de documentos, con soporte AJAX JSON y formularios tradicionales).
  - `DocumentController` (entrega autenticada de manuales/anexos y streaming parcial de video).
  - `TransactionController` (CRUD y filtros de movimientos con `Movimiento::crearDesdeTipo()` y alertas de exceso).
  - `PageController` (rutas públicas `/`, `/terminos`, `/privacidad` despachadas por `Router`).
  - `ErrorController` (negociación HTML/JSON para códigos HTTP `400`–`503`).
  - `ClientErrorController` (recepción validada por mismo origen y tamaño máximo `MAX_BYTES` de errores JS del cliente).
- **Controladores orquestadores con inyección de servicios (6):**
  - `AuthController`, `CategoryController`, `RubroController`, `BudgetHistoryController`, `DashboardController`, `CategoryReportController`.

---

## 4. Arquitectura MVC-POO y Flujo de Peticiones

El diagrama superior muestra la arquitectura completa de 6 capas (incluyendo el **Patrón Adaptador** en `controllers/` y `models/` para preservar 100 % de compatibilidad con las vistas y formularios existentes) y el diagrama inferior detalla paso a paso el flujo de una petición real de registro de gasto con polimorfismo y alerta presupuestal.

![Arquitectura MVC-POO y Flujo de Peticiones](img/uml/diagrama_arquitectura_flujo.png)

### Diagrama de Arquitectura (Mermaid)

```mermaid
flowchart LR
    subgraph Cliente["1. Vistas y Cliente"]
        V["views/ & public/\n(HTML5, CSS3, JS, Chart.js)"]
    end

    subgraph Entrada["2. Adaptadores / Router"]
        A["controllers/*.php (16)\nmodels/*.php (9)\nApp\\Core\\Router"]
    end

    subgraph Ctrl["3. Controladores POO"]
        C["src/Controllers/ (12)\nApp\\Core\\Controller"]
    end

    subgraph Negocio["4. Servicios y Entidades"]
        S["src/Services/ (11)\nMailService (PHPMailer)"]
        E["src/Entities/ (8)\nUsuario, Rubro, Movimiento\nIngreso / Gasto"]
    end

    subgraph Datos["5. Modelos y Conexión PDO"]
        M["src/Models/BaseModel\n+ 9 Modelos PDO"]
        DB["App\\Core\\Database\n(Singleton PDO)"]
    end

    subgraph DBServer["6. Persistencia"]
        SQL[("MySQL 8 InnoDB\n6 Tablas · 25 SPs · 6 Triggers")]
    end

    V -->|"HTTP GET/POST + CSRF"| A
    A -->|"bootstrap.php (PSR-4)"| C
    C --> S
    C --> M
    S --> E
    S --> M
    M --> E
    M --> DB
    DB -->|"Sentencias preparadas / CALL sp_..."| SQL
```

### Ciclo de vida estándar de una petición protegida

1. **Petición HTTP desde vista o navegador:** el usuario abre una vista (ej. `views/transactions/index.php`) o envía un formulario hacia un punto de entrada en `controllers/*.php` (o una ruta pública en `config/routes.php` gestionada por `Router`).
2. **Arranque PSR-4 y entorno:** el adaptador carga `bootstrap.php` (autoload de Composer + `vlucas/phpdotenv`) y `config/session.php`.
3. **Control de sesión y seguridad (`App\Core`):** `Auth::requireAuth()` (o `requerir_login()`) ejecuta `Session::start()`, envía cabeceras `no-store`, verifica expiración por inactividad (`30 min`), restaura sesión por cookie `recordarme` si aplica (`Auth::restoreRememberedSession()`), valida `Csrf::validate()` en operaciones de escritura y renueva `ultima_actividad`.
4. **Orquestación en Controlador y Servicio:** el controlador (`src/Controllers/*`) valida entradas, delega reglas de negocio al servicio (`src/Services/*`) y construye entidades validadas (`src/Entities/*`), por ejemplo `Movimiento::crearDesdeTipo()` → `Ingreso` o `Gasto`.
5. **Persistencia unificada sobre `BaseModel` y `Database`:** el modelo (`src/Models/*`) obtiene la conexión PDO única mediante `Database::getInstance()->getConnection()`, ejecuta consultas preparadas o `CALL sp_...` drenando conjuntos de resultados pendientes (`clearPendingResults()`) y registra cualquier fallo en `ManejadorErrores`.
6. **Respuesta al cliente:** el controlador devuelve datos a la vista HTML (`extract()` / `render()`), descarga un archivo (CSV con BOM UTF-8, vista imprimible PDF, documento o video MP4 `206`), responde JSON (AJAX/keepalive) o realiza una redirección HTTP `302` siguiendo el patrón *Post/Redirect/Get (PRG)*.

---

## 5. Patrones de diseño aplicados

| Patrón | Clases donde se aplica | Beneficio concreto en el proyecto |
| :--- | :--- | :--- |
| **Singleton** | `App\Core\Database` | Garantiza una sola conexión PDO compartida por petición HTTP para los 9 modelos. |
| **Template Method / Clase Base Abstracta** | `App\Models\BaseModel`, `App\Core\Controller` | Elimina código repetido de consultas preparadas, drenado de `CALL sp_...`, manejo de transacciones, logging y respuestas HTTP. |
| **Polimorfismo + Factory Method** | `Movimiento` → `Ingreso` / `Gasto` (`crearDesdeTipo()`, `fromArray()`) | Permite resumir ingresos, gastos y saldo en `TransactionModel::summarize()` sin duplicar lógica condicional. |
| **Patrón Adaptador (Strangler Fig)** | `controllers/*.php` (16), `models/*.php` (9) | Permite migrar el 100 % de la lógica a `src/` manteniendo intactas las rutas, formularios y vistas existentes. |
| **Inyección de Dependencias (DI)** | Constructores de todos los `Controllers`, `Services` y `BaseModel` | Permite inyectar modelos, servicios o conexiones PDO alternativas en pruebas automáticas sin acoplarse a variables globales (`global $conn`). |
| **Post / Redirect / Get (PRG)** | Todos los flujos de escritura (`store`, `update`, `delete`) | Evita envíos duplicados al recargar el navegador tras guardar o editar registros. |

---

## 6. Inventario de anexos generados

| Recurso | Ubicación | Descripción |
| :--- | :--- | :--- |
| Documentación completa (Markdown) | `public/docs/poo_architecture.md` | Documento técnico visible en GitHub y en el visor interno de la aplicación. |
| Anexo exportado en PDF | `public/docs/poo_architecture.pdf` | Versión PDF maquetada con los tres diagramas UML en alta resolución. |
| Diagrama UML de Entidades (PNG) | `public/docs/img/uml/diagrama_clases_entidades.png` | Clases de dominio, cardinalidades, herencia `Movimiento` y `EntityValidator`. |
| Diagrama UML de Núcleo y Capas (PNG) | `public/docs/img/uml/diagrama_clases_nucleo_capas.png` | `Core`, `BaseModel` + 9 modelos, 11 servicios y 12 controladores. |
| Diagrama de Arquitectura y Flujo (PNG) | `public/docs/img/uml/diagrama_arquitectura_flujo.png` | Arquitectura de 6 capas + diagrama de secuencia de una petición real. |
