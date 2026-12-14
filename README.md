#  Finanzas Personales

<p align="center">
  <img src="https://img.shields.io/badge/FINANZAS_PERSONALES-6D28D9?style=for-the-badge&labelColor=1E1B4B" alt="Finanzas Personales">
  <br>
  <strong>Organiza tu dinero. Controla tus gastos. Planifica tu futuro.</strong>
  <br><br>
  Aplicación web para la gestión de finanzas personales y presupuestos.
  <br><br>
  <!-- <a href="https://finanzas.nexohuila.com">
    <img src="https://img.shields.io/badge/Visitar_aplicación-6D28D9?style=for-the-badge&logo=googlechrome&logoColor=white" alt="Visitar aplicación">
  </a> -->
  NO DISPONIBLE
</p>

---

##  Sobre el proyecto

**Finanzas Personales** es una aplicación web multiusuario diseñada para facilitar la administración del dinero mediante el registro de ingresos y gastos, la organización por categorías y la planificación de presupuestos personalizados.

El proyecto nace de una problemática cotidiana: muchas personas no llevan un control organizado de sus finanzas, desconocen cuánto dinero gastan realmente y tienen dificultades para distribuir sus ingresos de manera responsable.

La aplicación ofrece una solución práctica que permite registrar movimientos financieros, establecer límites de gasto y comparar automáticamente los presupuestos planificados con los valores realmente ejecutados.

Su propósito es convertir la administración del dinero en un proceso más sencillo, organizado y consciente.

##  Integrantes del Equipo
- Julio Andrés Casanova Ramírez
- Karoll Nikol Coronado Bermeo
- Jaime Andrés Ladino Montealegre
- Laura Daniela Isanoa Estrada
- Juan Manuel Barreiro Polo

##  Objetivo

Desarrollar una herramienta digital que permita a cada usuario gestionar sus ingresos y gastos, distribuir sus recursos mediante presupuestos por periodos y categorías, y consultar su situación financiera para mejorar sus hábitos de consumo, fomentar el ahorro y facilitar la toma de decisiones económicas.

---

##  Funcionalidades

<table>
  <tr>
    <td width="50%">
      <h3> Gestión de usuarios</h3>
      <ul>
        <li>Registro de usuarios.</li>
        <li>Inicio y cierre de sesión.</li>
        <li>Información financiera independiente.</li>
        <li>Acceso privado a los registros.</li>
      </ul>
    </td>
    <td width="50%">
      <h3> Movimientos financieros</h3>
      <ul>
        <li>Registro de ingresos y gastos.</li>
        <li>Clasificación por tipo de movimiento.</li>
        <li>Asociación con categorías y rubros.</li>
        <li>Consulta del historial financiero.</li>
      </ul>
    </td>
  </tr>
  <tr>
    <td width="50%">
      <h3> Categorías y rubros</h3>
      <ul>
        <li>Organización de gastos por categorías.</li>
        <li>División en rubros específicos.</li>
        <li>Personalización de la distribución del dinero.</li>
        <li>Control detallado de los consumos.</li>
      </ul>
    </td>
    <td width="50%">
      <h3> Presupuestos</h3>
      <ul>
        <li>Creación de presupuestos por periodo.</li>
        <li>Asignación de montos por rubro.</li>
        <li>Seguimiento de gastos ejecutados.</li>
        <li>Comparación entre lo planeado y lo gastado.</li>
        <li>Identificación de límites excedidos.</li>
      </ul>
    </td>
  </tr>
</table>

##  ¿Cómo funciona?

La aplicación sigue un proceso sencillo de planificación y seguimiento financiero:

<table>
  <tr>
    <td align="center" width="16%">
      <h2>01</h2>
      <strong>Regístrate</strong>
      <br>
      <sub>Crea tu cuenta personal.</sub>
    </td>
    <td align="center" width="16%">
      <h2>02</h2>
      <strong>Registra</strong>
      <br>
      <sub>Crea tus categorías y Rubros, y agrega tus ingresos y gastos.</sub>
    </td>
    <td align="center" width="16%">
      <h2>03</h2>
      <strong>Clasifica</strong>
      <br>
      <sub>Organiza tus movimientos.</sub>
    </td>
    <td align="center" width="16%">
      <h2>04</h2>
      <strong>Planifica</strong>
      <br>
      <sub>Define tus presupuestos.</sub>
    </td>
    <td align="center" width="16%">
      <h2>05</h2>
      <strong>Controla</strong>
      <br>
      <sub>Compara tus gastos.</sub>
    </td>
    <td align="center" width="16%">
      <h2>06</h2>
      <strong>Mejora</strong>
      <br>
      <sub>Toma mejores decisiones.</sub>
    </td>
  </tr>
</table>


##  Tecnologías

- **Frontend:** HTML5, CSS3, JavaScript.
- **Backend:** PHP 8+ (arquitectura orientada a objetos POO con autoload **PSR-4** vía Composer).
- **Dependencias PHP:** `vlucas/phpdotenv` y `phpmailer/phpmailer`.
- **Base de datos:** MySQL.
- **Contenedores:** Docker y Docker Compose.
- **Control de versiones:** Git y GitHub.

##  Estructura del proyecto

```text
finanzas_personales/
├── bootstrap.php          # Arranque central (autoload PSR-4 y variables .env)
├── composer.json          # Dependencias y mapeo PSR-4 ("App\\": "src/")
├── src/                   # Arquitectura orientada a objetos (POO)
│   ├── Core/              # Núcleo (App, Database, Session, Auth, Csrf, Router, Controller)
│   ├── Entities/          # Entidades del dominio (Usuario, Categoria, Rubro, Movimiento...)
│   ├── Models/            # Modelos PDO sobre BaseModel
│   ├── Controllers/       # Controladores POO
│   └── Services/          # Servicios de aplicación y reglas de negocio
├── config/                # Configuración global, rutas, sesión y manejo de errores
├── controllers/           # Adaptadores de entrada hacia src/Controllers/
├── models/                # Adaptadores de compatibilidad hacia src/Models/
├── views/                 # Vistas HTML/PHP
├── database/              # Esquema SQL, vistas y procedimientos almacenados
└── public/                # Recursos públicos, CSS, JS, imágenes y docs/
```

##  Documentación

Toda la documentación del proyecto está en Markdown dentro de [`public/docs/`](public/docs/README.md):

- [Manual de usuario](public/docs/user_manual.md)
- [Manual técnico](public/docs/technical_manual.md)
- [Arquitectura POO y Diagramas UML](public/docs/poo_architecture.md)
- [Plan de Aseguramiento de Calidad (PAC)](public/docs/pac.md)
- [Especificación de requisitos (SRS)](public/docs/srs.md)
- [Modelo entidad-relación (MER)](public/docs/mer.md)
- [Log de errores y sugerencias](public/docs/error_log.md)
- [Instrumentos de calidad](public/docs/quality_instruments.md)

##  Aplicación desplegada

<p align="center">
  <br>
  <strong>¡Comienza a organizar tus finanzas!</strong>
  <br><br>
  <!-- <a href="https://finanzas.nexohuila.com">
    <img src="https://img.shields.io/badge/ACCEDER_A_FINANZAS_PERSONALES-6D28D9?style=for-the-badge&logo=googlechrome&logoColor=white" alt="Acceder a Finanzas Personales">
  </a> -->
  <img src="https://img.shields.io/badge/ACCEDER_A_FINANZAS_PERSONALES-6D28D9?style=for-the-badge&logo=googlechrome&logoColor=white" alt="Acceder a Finanzas Personales">
  <br><br>
  <!-- <a href="https://finanzas.nexohuila.com">https://finanzas.nexohuila.com</a> -->
</p>

##  Ejecutar con Docker

Requisitos: Docker y Docker Compose. No hace falta instalar PHP ni MySQL.

**Desarrollo**

```bash
docker compose up --build        # http://localhost:8080
docker compose --profile tools up   # además, phpMyAdmin en http://localhost:8081
docker compose down -v           # borra la base para empezar de cero
```

El código se monta desde la carpeta del proyecto (guardas y recargas) y la base se crea sola la primera vez con `database/schema.sql`.

**Producción**

```bash
cp .env.example .env.production   # rellena APP_URL, APP_KEY, DB_USER, DB_PASS, DB_ROOT_PASSWORD, MAIL_*
docker compose -f docker-compose.prod.yml --env-file .env.production up -d --build
```

- La app queda en `127.0.0.1:8080`: pon delante un proxy con HTTPS (Nginx, Caddy, Traefik) que envíe `X-Forwarded-Proto`.
- La primera vez importa la estructura de la base con `database/schema.sql` (tablas, vista, procedimientos almacenados y triggers, sin datos de prueba):
  `docker compose -f docker-compose.prod.yml --env-file .env.production exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/schema.sql`
- Las rutas y redirecciones salen de `config/app.php` (`app_url()` y `redirigir()`): si la app cuelga de una subcarpeta o el proxy quita un prefijo, define `APP_BASE_PATH`.

##  Licencia

Licencia de uso académico y no comercial. Consulta el archivo [LICENSE](LICENSE).

##  Privacidad de la información

El sistema está diseñado bajo un modelo multiusuario. Cada cuenta administra su propia información financiera, manteniendo separados los movimientos, categorías, rubros y presupuestos de los diferentes usuarios.

##  ¿Qué buscamos?

Más que registrar números, buscamos facilitar mejores decisiones financieras.

- Identificar gastos innecesarios y gastos hormiga.
- Distribuir los ingresos de manera organizada.
- Establecer límites de consumo.
- Hacer seguimiento al cumplimiento de los presupuestos.
- Fomentar el ahorro y la responsabilidad financiera.
- Tener una visión clara de la economía personal.

---

<p align="center">
  <strong> FINANZAS PERSONALES</strong>
  <br>
  <sub>Tu dinero, tus decisiones, tu futuro.</sub>
  <br><br>
  <sub>Desarrollado como proyecto de formación.</sub>
</p>
