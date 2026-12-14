# MANUAL TÉCNICO
## Sistema de Gestión Financiera Personal y Presupuestos (Versión POO)

**Instructor:** José de Jesús Motta Vargas  
**Programa:** Análisis y Desarrollo de Software (ADSO)  
**Centro de formación:** Centro de la Industria, la Empresa y los Servicios – SENA  
**Ficha:** 3407799 · Neiva – Huila  

**Integrantes:**
- Julio Andrés Casanova Ramírez
- Laura Daniela Isanoa Estrada
- Karoll Nikol Coronado Bermeo
- Juan Manuel Barreiro Polo
- Jaime Andrés Ladino Montealegre

---

## 1. Introducción y Propósito

El **Sistema de Gestión Financiera Personal y Presupuestos** es una aplicación web multiusuario diseñada para el control financiero personal mediante planificación por **presupuesto mensual**, **categorías**, **rubros con vigencia y monto proyectado** y registro de **movimientos** (ingresos y gastos), junto con reportes analíticos, alertas presupuestales y un módulo documental integrado.

En su versión **POO (Programación Orientada a Objetos)**, el proyecto evolucionó desde un esquema procedural hacia una arquitectura modular en capas bajo el estándar **PSR-4** (`App\`), con conexión centralizada mediante **PDO (`pdo_mysql`)**, eliminación de la variable global `$conn`, entidades de dominio con encapsulamiento y polimorfismo, servicios de negocio, envío de correos con **PHPMailer** y protección **CSRF** y de sesiones.

---

## 2. Estructura de Directorios, PSR-4 y Dependencias (`composer.json`)

### 2.1. Estructura de directorios

```text
finanzas_personales/
├── bootstrap.php                   # Carga vendor/autoload.php y variables .env (Dotenv)
├── composer.json                   # Dependencias PHP y autoload PSR-4 ("App\\": "src/")
├── composer.lock                   # Versiones fijadas de dependencias
├── index.php                       # Redirección / entrada raíz
├── Dockerfile                      # Imagen PHP-Apache con extensiones mysqli y pdo_mysql
├── docker-compose.yml              # Orquestación local (app + db MySQL)
├── docker-compose.prod.yml         # Configuración de despliegue en producción
├── .env.example                    # Plantilla de variables de entorno (sin secretos)
├── config/
│   ├── app.php                     # Entorno, zona horaria, URLs base y redirigir()
│   ├── connection.php              # Compatibilidad legada hacia la conexión MySQL
│   ├── documents.php               # Adaptador hacia App\Services\DocumentService
│   ├── env.php                     # Lectura segura de variables de entorno
│   ├── error_handler.php           # Manejador global de errores/excepciones (ManejadorErrores)
│   ├── routes.php                  # Definición de rutas del enrutador
│   └── session.php                 # Adaptador hacia App\Core\Session / Auth / Csrf
├── controllers/                    # Adaptadores procedurales hacia src/Controllers/
├── models/                         # Adaptadores procedurales hacia src/Models/
├── database/
│   └── schema.sql                  # DDL completo: 6 tablas, vista, 24 SP y 6 triggers
├── public/
│   ├── index.php                   # Front Controller público
│   ├── css/                        # Hojas de estilo modulares
│   ├── js/                         # Scripts Vanilla JS (gráficos, filtros, error_logger)
│   ├── img/                        # Recursos gráficos
│   ├── video/                      # Anexos multimedia
│   └── docs/                       # Repositorio documental (manuales, arquitectura POO + UML, SRS, PAC, MER)
├── src/                            # Código fuente POO (namespace raíz App\)
│   ├── Core/                       # Núcleo transversal (App, Database, Session, Auth, Csrf, Controller, Router)
│   ├── Entities/                   # Entidades de dominio (Usuario, Categoria, Rubro, Movimiento/Ingreso/Gasto, HistorialPresupuesto)
│   ├── Models/                     # Acceso a datos con PDO (BaseModel y modelos por módulo)
│   ├── Controllers/                # Controladores HTTP orientados a objetos
│   └── Services/                   # Lógica de negocio, reportes, correos y catálogo documental
├── storage/
│   └── logs/                       # Registro de errores en Markdown (error_log.md)
└── views/                          # Vistas HTML/PHP organizadas por módulo
```

### 2.2. Autoload PSR-4 y dependencias (`composer.json`)

El archivo `composer.json` configura el estándar **PSR-4** mapeando el namespace `App\` a la carpeta `src/`:

```json
{
    "license": "proprietary",
    "require": {
        "vlucas/phpdotenv": "^5.7",
        "phpmailer/phpmailer": "^7.2"
    },
    "autoload": {
        "psr-4": {
            "App\\": "src/"
        }
    }
}
```

- **`vlucas/phpdotenv` (`^5.7`):** carga las variables definidas en `.env` de forma inmutable mediante `bootstrap.php` y `App\Core\Database`.
- **`phpmailer/phpmailer` (`^7.2`):** gestiona el envío autenticado por SMTP de correos de bienvenida y recuperación de contraseña desde `App\Services\MailService`.
- **`vendor/`:** se instala localmente con `composer install` y no se rastrea en Git (listado en `.gitignore`).

---

## 3. Arquitectura POO y Diseño de Clases

### 3.1. Eliminación de `global $conn` y conexión centralizada con PDO

En la versión procedural anterior, cada modelo dependía de la variable global `$conn` (`mysqli`). En la arquitectura POO:

1. **`App\Core\Database` (`src/Core/Database.php`)** encapsula la conexión **PDO** (`mysql:host=...;port=...;dbname=...;charset=utf8mb4`) leyendo las credenciales desde variables de entorno (prioridad: variables del proceso/Docker > `.env` > valores por defecto).
2. Configura `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC` y `PDO::ATTR_EMULATE_PREPARES => false` (consultas preparadas nativas).
3. Permite acceso compartido con `Database::getInstance()->getConnection()` o inyección por constructor en pruebas y servicios.
4. **`App\Models\BaseModel` (`src/Models/BaseModel.php`)** recibe `Database` o `PDO` por constructor (sin `global $conn`) y centraliza `query()`, `queryOne()`, `queryScalar()`, `execute()`, `executeAffected()`, `lastInsertId()`, `callProcedure()`, `callProcedureOne()`, `callProcedureExecute()`, `clearPendingResults()` (liberación de cursores `nextRowset()`/`closeCursor()`) y `transaction()`.

### 3.2. Capas bajo `src/` (`App\`)

| Namespace | Responsabilidad | Clases principales |
| :--- | :--- | :--- |
| **`App\Core`** | Infraestructura transversal | `App`, `Database` (PDO), `Session` (expiración 30 min, `HttpOnly`, `SameSite=Lax`), `Auth` (`login`, `logout`, `check`, `requireAuth`), `Csrf` (`token`, `validate`, `inputField`), `Controller` (`render`, `redirect`, `json`, `verifyCsrf`), `Router`. |
| **`App\Entities`** | Entidades de dominio con encapsulamiento, validaciones y polimorfismo | `EntityValidator`, `Usuario`, `Categoria`, `Rubro`, `Movimiento` (abstracta), `Ingreso`, `Gasto` (`getTipo()`, `getSigno()`, `calcularImpactoBalance()`), `HistorialPresupuesto` (`getDiferencia()`). |
| **`App\Models`** | Persistencia PDO y ejecución de SQL / procedimientos almacenados | `BaseModel` (abstracta), `UserModel`, `PasswordResetModel`, `CategoryModel`, `RubroModel`, `TransactionModel`, `DashboardModel`, `BudgetHistoryModel`, `CategoryReportModel`, `ProfileModel`. |
| **`App\Controllers`** | Recepción de peticiones HTTP/AJAX, validación CSRF/entrada y respuesta | `AuthController`, `CategoryController`, `RubroController`, `TransactionController`, `DashboardController`, `BudgetHistoryController`, `CategoryReportController`, `ProfileController`, `DocumentController`, `PageController`, `ErrorController`, `ClientErrorController`. |
| **`App\Services`** | Reglas de negocio, cálculos, correo y gestión documental | `AuthService`, `PasswordResetService`, `CategoryService`, `RubroService`, `RubroQuotaService`, `DashboardService`, `BudgetHistoryService`, `CategoryReportService`, `DocumentCatalog`, `DocumentService`, `MailService`. |

> **Compatibilidad progresiva:** Los archivos en `controllers/*.php` y `models/*.php` actúan como adaptadores ligeros hacia las clases en `src/`, permitiendo que las vistas actuales funcionen sin romper rutas existentes.

---

## 4. Modelo de Base de Datos (Consistencia con el MER y `database/schema.sql`)

La base de datos `finanzas_personales` (motor **InnoDB**, codificación `utf8mb4`) está compuesta por **6 tablas**, **1 vista**, **24 procedimientos almacenados** y **6 triggers** definidos en `database/schema.sql`:

### 4.1. Tablas del Modelo Entidad-Relación (6 tablas)

1. **`usuarios`**
   - `id_usuario` (`INT AUTO_INCREMENT PK`), `nombre` (`VARCHAR(50) NOT NULL`), `correo` (`VARCHAR(100) NOT NULL UNIQUE`), `contrasena` (`VARCHAR(255) NOT NULL`), `fecha_registro` (`DATETIME DEFAULT CURRENT_TIMESTAMP`), `presupuesto_mensual` (`DECIMAL(12,2)`).
   - Restricción: `chk_usuarios_presupuesto` (`presupuesto_mensual >= 0`).
2. **`categorias`**
   - `id_categoria` (`INT AUTO_INCREMENT PK`), `id_usuario` (`INT NOT NULL FK -> usuarios`), `nombre` (`VARCHAR(50) NOT NULL`), `descripcion` (`VARCHAR(255)`).
   - Integridad: `ON UPDATE CASCADE ON DELETE RESTRICT`.
3. **`rubros`**
   - `id_rubro` (`INT AUTO_INCREMENT PK`), `id_categoria` (`INT NOT NULL FK -> categorias`), `nombre` (`VARCHAR(50) NOT NULL`), `monto_proyectado` (`DECIMAL(12,2) NOT NULL`), `fecha_inicio` (`DATE NOT NULL`), `fecha_fin` (`DATE NOT NULL`).
   - Restricciones: `chk_rubros_monto` (`monto_proyectado >= 0`), `chk_rubros_fechas` (`fecha_fin >= fecha_inicio`).
4. **`movimientos`**
   - `id_movimiento` (`INT AUTO_INCREMENT PK`), `id_rubro` (`INT NOT NULL FK -> rubros`), `tipo` (`ENUM('ingreso','gasto') NOT NULL`), `monto` (`DECIMAL(12,2) NOT NULL`), `fecha` (`DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`), `descripcion` (`VARCHAR(255)`).
   - Restricción e índices: `chk_movimientos_monto` (`monto > 0`), `idx_movimientos_fecha`, `idx_movimientos_rubro_fecha`.
5. **`historial_presupuesto`**
   - `id_historial` (`INT AUTO_INCREMENT PK`), `id_usuario` (`INT NOT NULL FK -> usuarios`), `presupuesto_anterior` (`DECIMAL(12,2) NOT NULL`), `presupuesto_nuevo` (`DECIMAL(12,2) NOT NULL`), `fecha_cambio` (`DATETIME DEFAULT CURRENT_TIMESTAMP`).
   - Índice: `idx_historial_usuario_fecha (id_usuario, fecha_cambio)`.
6. **`recuperacion_contrasena`**
   - `id_recuperacion` (`INT AUTO_INCREMENT PK`), `id_usuario` (`INT NOT NULL FK -> usuarios ON DELETE CASCADE`), `token_hash` (`CHAR(64) NOT NULL UNIQUE`), `expira_en` (`DATETIME NOT NULL`), `usado_en` (`DATETIME NULL`), `creado_en` (`DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`).
   - Índice: `idx_recuperacion_usuario (id_usuario, creado_en)`.

### 4.2. Vista, Procedimientos Almacenados y Triggers

- **Vista `v_balance_mensual`:** consolida `ingresos`, `gastos` y `balance` mensual por `id_usuario`.
- **Triggers (6):**
  - `trg_usuarios_bi`: normaliza `correo` (`LOWER(TRIM(...))`) y valida `presupuesto_mensual >= 0`.
  - `trg_usuarios_au`: registra automáticamente en `historial_presupuesto` cuando cambia `presupuesto_mensual`.
  - `trg_movimientos_bi` / `trg_movimientos_bu`: garantizan `monto > 0`.
  - `trg_rubros_bi` / `trg_rubros_bu`: garantizan `fecha_fin >= fecha_inicio` y `monto_proyectado >= 0`.
- **Procedimientos almacenados (`sp_*`, 24 en total):**
  - Usuarios y recuperación (11): `sp_registrar_usuario`, `sp_obtener_usuario_por_id`, `sp_obtener_usuario_por_email`, `sp_obtener_credenciales_usuario`, `sp_correo_en_uso`, `sp_actualizar_usuario`, `sp_actualizar_presupuesto`, `sp_eliminar_usuario`, `sp_crear_token_recuperacion`, `sp_validar_token_recuperacion`, `sp_restablecer_contrasena`.
  - Categorías y rubros (5): `sp_crear_categoria`, `sp_categoria_nombre_existe`, `sp_contar_relaciones_categoria`, `sp_listar_rubros_usuario`, `sp_eliminar_rubro` *(los movimientos se registran y actualizan mediante sentencias preparadas PDO en `TransactionModel`)*.
  - Dashboard y reportes (8): `sp_balance_usuario`, `sp_dashboard_resumen`, `sp_dashboard_movimientos_recientes`, `sp_dashboard_balance_mensual`, `sp_dashboard_gastos_categoria`, `sp_dashboard_presupuesto_categoria`, `sp_reporte_por_categoria`, `sp_reporte_totales_periodo`.

---

## 5. Guía de Instalación Local (Laragon / Apache), `.env` y Base de Datos

### 5.1. Requisitos previos
- **PHP 8.2+** con extensiones `pdo_mysql`, `mysqli`, `mbstring`, `openssl`, `json`.
- **MySQL 8.0+** o **MariaDB 10.6+**.
- **Composer** y **Laragon** (Apache + MySQL) o **Docker Desktop**.

### 5.2. Instalación paso a paso en Laragon / Apache
1. Ubicar el proyecto en `C:\laragon\www\finanzas_personales`.
2. Abrir una terminal en la raíz del proyecto e instalar dependencias PHP:
   ```powershell
   composer install
   ```
3. Crear el archivo de entorno a partir de la plantilla:
   ```powershell
   copy .env.example .env
   ```
4. Editar `.env` con la configuración local:
   ```ini
   APP_NAME="Finanzas Personales"
   APP_ENV=development
   APP_DEBUG=true
   APP_URL=http://finanzas_personales.test
   APP_BASE_PATH=auto
   APP_TRUST_PROXY=false
   APP_TIMEZONE=America/Bogota
   APP_LOCALE=es_CO
   APP_CURRENCY=COP

   # Correo SMTP (opcional en desarrollo; requerido para bienvenida y recuperación)
   MAIL_HOST=smtp.gmail.com
   MAIL_PORT=587
   MAIL_ENCRYPTION=tls
   MAIL_USERNAME=
   MAIL_PASSWORD=
   MAIL_FROM_ADDRESS=
   MAIL_FROM_NAME="Finanzas Personales"
   MAIL_TIMEOUT=15

   # Base de datos MySQL
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=finanzas_personales
   DB_USER=root
   DB_PASS=
   ```
5. Crear la base de datos e importar `database/schema.sql`:
   ```sql
   CREATE DATABASE IF NOT EXISTS finanzas_personales
     CHARACTER SET utf8mb4
     COLLATE utf8mb4_unicode_ci;
   ```
   Luego ejecutar en HeidiSQL, phpMyAdmin o CLI:
   ```powershell
   mysql -u root -p finanzas_personales < database/schema.sql
   ```
6. Iniciar **Apache** y **MySQL** en Laragon y acceder desde el navegador a:
   - `http://finanzas_personales.test/public/index.php` (o `http://localhost/finanzas_personales/public/index.php`).

### 5.3. Despliegue alternativo con Docker
```powershell
docker compose up -d --build
```
El contenedor monta la aplicación en el puerto definido por `APP_PORT` (por defecto `8080`) con `pdo_mysql` habilitado desde el `Dockerfile`.

---

## 6. Seguridad y Operación

- **Sesiones y autenticación (`App\Core\Session` / `Auth`):** cookies `HttpOnly` y `SameSite=Lax`, expiración por inactividad de 30 minutos y regeneración de ID al iniciar sesión o cambiar contraseña.
- **CSRF (`App\Core\Csrf`):** validación con `hash_equals()` en todos los formularios de cambio de estado (autenticación, cierre de sesión, categorías, rubros, movimientos, presupuesto y perfil).
- **Protección de directorios (`.htaccess`):** Apache bloquea el acceso HTTP directo a `.env`, `src/`, `config/`, `storage/`, `database/`, `vendor/`, `bootstrap.php` y archivos de Composer.
- **Manejo de errores (`config/error_handler.php` + `ErrorController`):** registra trazas en `storage/logs/error_log.md` con identificador `ERR-AAAAMMDD-XXXXXX` y oculta detalles técnicos cuando `APP_DEBUG=false`.
- **Gestión documental (`DocumentCatalog` / `DocumentService` / `DocumentController`):** entrega manuales, diagramas y anexos de `public/docs/` únicamente a usuarios con sesión activa.
