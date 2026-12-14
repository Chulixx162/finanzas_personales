# Plan de Aseguramiento de Calidad (PAC)
## Sistema de Gestión Financiera Personal y Presupuestos
**Instructor:**

José de Jesús Motta Vargas

**Integrantes:**

Julio Andrés Casanova Ramírez

Laura Daniela Isanoa Estrada

Karoll Nikol Coronado Bermeo

Juan Manuel Barreiro Polo

Jaime Andrés Ladino Montealegre

**Programa:**

Análisis y Desarrollo de Software (ADSO)

**Centro de formación:**

Centro de la Industria, la Empresa y los Servicios – SENA

**Ficha:**

3407799

Neiva – Huila

## Introducción
La calidad de un software no depende solo de escribir código: exige planificar revisiones, aplicar estándares, probar y dejar evidencia de los resultados. Este Plan de Aseguramiento de Calidad (PAC) organiza las actividades, criterios, responsables y procedimientos con los que el equipo promoverá la calidad del **Sistema de Gestión Financiera Personal y Presupuestos**, una aplicación web multiusuario desarrollada con PHP con Programación Orientada a Objetos (POO), MySQL, HTML5 y CSS3 sobre Laragon, que permite registrar ingresos y gastos, clasificarlos por categorías y compararlos con un presupuesto mensual distribuido en rubros.

El Plan de Aseguramiento de Calidad (PAC) toma como base el SRS del proyecto y todos sus componentes para definir los casos de prueba, cada uno con su procedimiento y su resultado esperado, de modo que desde el inicio quede claro qué significa que una función esté bien implementada y qué evidencia se necesita para demostrarlo. Esta versión del PAC está alineada con la versión vigente del SRS, que migra el sistema a PHP orientado a objetos, y con el esquema de base de datos actual: seis tablas (usuarios, categorias, rubros, movimientos, historial_presupuesto y recuperacion_contrasena), 23 historias de usuario y 10 módulos funcionales (RF-01 a RF-10). El presupuesto es un monto mensual del usuario que se distribuye en rubros; solo los rubros tienen monto proyectado y periodo, las categorías únicamente agrupan rubros y cada movimiento pertenece obligatoriamente a un rubro.

## Tabla de contenido

**1. Generalidades del proyecto**

- 1.1 Descripción del proyecto
- 1.2 Objetivos y alcance del PAC
- 1.3 Definiciones y siglas

**2. Requisitos de calidad**

- 2.1 Requisitos funcionales
- 2.2 Requisitos no funcionales

**3. Estándares y procedimientos**

- 3.1 Convenciones de código
- 3.2 Reglas de documentación
- 3.3 Gestión de versiones
- 3.4 Métodos de revisión
- 3.5 Seguimiento del trabajo en Trello

**4. Aplicación del PAC en el ciclo de desarrollo**

**5. Revisiones e inspecciones**

- 5.1 Revisión de requisitos
- 5.2 Revisión de diseño
- 5.3 Revisión de código y documentos

**6. Plan de pruebas**

- 6.1 Tipos de pruebas, entorno y estrategia
- 6.2 Casos de prueba (6.2.1 a 6.2.11 por módulo)
- 6.3 Criterios de aceptación
- 6.4 Formato de ejecución de casos de prueba
- 6.5 Matriz de trazabilidad: historias de usuario y casos de prueba

**7. Gestión de defectos**

- 7.1 Registro y priorización
- 7.2 Asignación y corrección
- 7.3 Verificación y repetición de pruebas
- 7.4 Formato de registro de defectos

**8. Roles y responsabilidades**

**9. Aseguramiento frente a control de calidad**

**10. Indicadores de seguimiento**

**11. Registros e informes**

- 11.1 Formatos de pruebas
- 11.2 Informes de resultados
- 11.3 Evidencias

**12. Beneficios, limitaciones y riesgos**

**13. Licenciamiento y condiciones de uso del proyecto**

**Conclusiones**

**Referencias**

## 1. Generalidades del proyecto
### 1.1 Descripción del proyecto
El Sistema de Gestión Financiera Personal y Presupuestos es una aplicación web pensada para que cualquier persona pueda llevar el control de su dinero de forma sencilla y ordenada. Muchas personas no tienen claro en qué gastan sus ingresos ni cuánto les queda al final del mes, y este sistema busca resolver esa necesidad poniendo la información financiera en un solo lugar y mostrándola de manera clara.

Cada persona crea su propia cuenta y trabaja únicamente con su información, que no es visible para otros usuarios. Dentro de ella puede registrar sus ingresos y sus gastos, clasificarlos en categorías propias, como alimentación, transporte o educación, y consultar su historial filtrándolo por fechas, tipo de movimiento o categoría.

Además la persona define su presupuesto mensual y lo reparte entre rubros, que son las divisiones de las categorías en las que planea gastar y que tienen un monto proyectado y un periodo. Las categorías no tienen presupuesto propio: solo los rubros lo tienen (por ejemplo, de \$1.000.000 mensuales: en alimentación, \$250.000 para mercado y \$150.000 para restaurantes; en transporte, \$200.000; y en educación, \$200.000). La suma de los montos proyectados de los rubros vigentes en un mes no puede superar el presupuesto mensual. Cada movimiento se registra en un rubro, y el sistema compara automáticamente lo planificado con lo gastado en cada rubro e indica cuánto se ha consumido, cuánto queda disponible y cuándo se superó el monto de un rubro, de modo que el usuario pueda tomar decisiones a tiempo. También guarda el historial de cambios de su presupuesto mensual, le muestra un resumen con sus ingresos, sus gastos y su saldo, y le permite generar reportes por categoría exportables en CSV y PDF. Además, la persona puede recuperar su contraseña por correo, gestionar su perfil y consultar los manuales del sistema.

Todos los valores se manejan en pesos colombianos (COP).

**Fuera del alcance del sistema:** conexión con bancos o pasarelas de pago, transacciones reales, asesoría financiera, aplicación móvil nativa, múltiples monedas, gráficos avanzados y roles administrativos dentro de la aplicación.

### 1.2 Objetivos y alcance del PAC
**Objetivo general.**

Garantizar que el sistema cumpla los requisitos del SRS, funcione de forma confiable y segura, y cuente con evidencias verificables de su calidad antes de la entrega.

**Objetivos específicos**

● Prevenir errores revisando requisitos, diseño y código desde las primeras etapas.

● Verificar con pruebas planificadas que cada historia de usuario y cada requerimiento funcional produzca el resultado esperado.

● Comprobar los requisitos no funcionales: seguridad, rendimiento, usabilidad, portabilidad y mantenibilidad.

● Establecer estándares de programación, documentación y control de versiones comunes para todo el equipo.

● Registrar, priorizar, corregir y volver a verificar los defectos que se detecten.

● Medir la calidad con indicadores sencillos y usar los resultados para mejorar el proceso.

**Alcance.**

El PAC cubre los diez módulos funcionales de la aplicación (RF-01 a RF-10: usuarios y autenticación, categorías, movimientos, presupuesto mensual, distribución del presupuesto, rubros, filtros y consultas, cálculos y resumen, seguridad y validación, y manuales del sistema), la arquitectura orientada a objetos, la base de datos y la documentación técnica.

### 1.3 Definiciones y siglas
| **Término**            | **Significado**                                                                                                                                                                                                                                                                    |
|------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| PAC                    | Plan de Aseguramiento de Calidad                                                                                                                                                                                                                                                   |
| QA / QC                | Aseguramiento de calidad (proceso) / control de calidad (producto)                                                                                                                                                                                                                 |
| SRS                    | Especificación de Requisitos de Software del proyecto                                                                                                                                                                                                                              |
| HU                     | Historia de usuario (HU-1 a HU-23)                                                                                                                                                                                                                                                 |
| RF / ERF               | Requerimiento funcional por módulo / requerimiento específico (ERF-01.1, etc.)                                                                                                                                                                                                     |
| RNF                    | Requerimiento no funcional (RNF-01 a RNF-21)                                                                                                                                                                                                                                       |
| CP                     | Caso de prueba (CP-01 a CP-81)                                                                                                                                                                                                                                                     |
| DEF                    | Defecto registrado (DEF-001, etc.)                                                                                                                                                                                                                                                 |
| COP                    | Peso colombiano                                                                                                                                                                                                                                                                    |
| FK / PK                | Llave foránea / llave primaria                                                                                                                                                                                                                                                     |
| XSS                    | Cross-Site Scripting                                                                                                                                                                                                                                                               |
| CSRF | Cross-Site Request Forgery (falsificación de petición en sitios cruzados) |
| POO | Programación Orientada a Objetos: abstracción, encapsulamiento, herencia y polimorfismo |
| Ejecución presupuestal | Porcentaje del monto proyectado de un rubro que ya fue gastado: (gastado ÷ monto proyectado del rubro) × 100 |
| Rubro | Subdivisión de una categoría, con su monto proyectado y su periodo (fecha de inicio y de fin). Es el único elemento con monto planificado: la categoría no tiene monto, y la suma de los rubros vigentes en un mes no puede superar el presupuesto mensual |
| Presupuesto mensual | Monto máximo que el usuario planea gastar al mes (campo presupuesto_mensual de la tabla usuarios); se distribuye entre sus rubros |

## 2. Requisitos de calidad
### 2.1 Requisitos funcionales
| **Módulo**                                                   | **Requerimientos** | **Historias de usuario** | **Función verificada**                                                                                                                                                                                                  |
|--------------------------------------------------------------|--------------------|--------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| RF-01 Gestión de usuarios y autenticación | ERF-01.1 a 01.6 | HU-1, HU-2, HU-3, HU-18, HU-19, HU-20 | Registro, inicio y cierre de sesión, control de acceso, recuperación de contraseña por correo y gestión del perfil |
| RF-02 Gestión de categorías | ERF-02.1 a 02.4 | HU-10 | Crear, consultar, editar y eliminar categorías (no se elimina una categoría que tenga rubros) |
| RF-03 Gestión de movimientos | ERF-03.1 a 03.4 | HU-4 a HU-8 | Registrar, consultar y modificar (editar) ingresos y gastos, restringiendo su eliminación por seguridad e integridad entre entidades; todo movimiento pertenece obligatoriamente a un rubro |
| RF-04 Gestión del presupuesto mensual | ERF-04.1 a 04.4 | HU-11, HU-12, HU-21 | Definir, consultar y modificar el presupuesto mensual y registrar su historial de cambios |
| RF-05 Distribución del presupuesto mensual | ERF-05.1 | HU-13 | Calcular cuánto del presupuesto mensual está distribuido en rubros y cuánto queda por distribuir |
| RF-06 Gestión de rubros | ERF-06.1 a 06.5 | HU-13, HU-14 | Crear, consultar, editar y eliminar rubros con monto proyectado y periodo; la suma de los rubros de un mes no puede superar el presupuesto mensual |
| RF-07 Filtros y consultas                                    | ERF-07.1 a 07.3    | HU-9                     | Filtrar por rango de fechas, tipo y categoría                                                                                                                                                                           |
| RF-08 Cálculos y resumen financiero | ERF-08.1 a 08.6 | HU-15, HU-16, HU-17, HU-22 | Totales, saldo, comparación presupuesto contra gasto real por rubro, alertas, panel de resumen y reportes por categoría exportables a CSV y PDF |
| RF-09 Seguridad y validación de datos | ERF-09.1 a 09.5 | HU-1, HU-18 | Cifrado, sentencias preparadas, validación, aislamiento por usuario y protección CSRF |
| RF-10 Consulta de manuales del sistema | ERF-10.1 a 10.2 | HU-23 | Listar, visualizar y descargar los manuales del sistema |

### 2.2 Requisitos no funcionales
| **Característica**            | **Requisitos**  | **Criterio verificable**                                                                                                                                                                                                |
|-------------------------------|-----------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Seguridad y privacidad | RNF-01 a RNF-05 | Contraseñas con password_hash; sentencias preparadas; escape de salida con htmlspecialchars; token CSRF en los formularios; regeneración del identificador de sesión al iniciar; expiración de sesión a los 30 minutos; respeto de la Ley 1581 de 2012 |
| Rendimiento                   | RNF-06 a RNF-08 | Respuesta en menos de 2 segundos; columnas de filtro indexadas; funcionamiento con al menos 10 usuarios concurrentes                                                                                                    |
| Disponibilidad y robustez     | RNF-09 a RNF-12 | Integridad referencial con llaves foráneas; montos en DECIMAL(12,2); errores sin detalles técnicos; respaldo de la base de datos al menos mensual                                                                       |
| Usabilidad                    | RNF-13 a RNF-16 | Un usuario nuevo se registra, crea una categoría y registra su primer movimiento en menos de 5 minutos; diseño adaptable; montos con separador de miles; contraste y tamaño de fuente legibles                          |
| Portabilidad y mantenibilidad | RNF-17 a RNF-21 | Chrome, Firefox y Edge (dos últimas versiones); Laragon con PHP 8.0 o superior; código orientado a objetos con los cuatro pilares, una clase por archivo y autoload PSR-4; credenciales en .env; código comentado; codificación utf8mb4 |

## 3. Estándares y procedimientos
### 3.1 Convenciones de código

**●** **Archivos:** organizados por responsabilidad (RNF-19): una clase por archivo con carga automática (autoload PSR-4); carpetas separadas para el núcleo (App, Database, Session, Auth, Csrf, Controller, Router), las entidades, los modelos, los controladores, los servicios (incluido MailService), las vistas y las hojas de estilo CSS; las credenciales de la base de datos y del correo en un archivo .env.

**●** **Nombres:** tablas y columnas en minúsculas con guión bajo (historial_presupuesto); clases en PascalCase (Movimiento, BaseModel); métodos y propiedades en camelCase (calcularImpactoBalance); clases CSS descriptivas y consistentes.

**●** **Base de datos:** llaves primarias y foráneas definidas, restricciones de integridad, montos en DECIMAL(12,2), codificación utf8mb4 e índices en usuario, categoría, rubro y fecha; seis tablas; solo la tabla rubros almacena montos planificados; la tabla movimientos se vincula obligatoriamente a un rubro (id_rubro); el presupuesto mensual se guarda en usuarios y su historial en historial_presupuesto; los tokens de recuperación de contraseña se guardan solo como hash.

**●** **Orientación a objetos:** abstracción (Movimiento, BaseModel y Controller son clases abstractas), encapsulamiento (atributos privados o protegidos con getters y setters validados), herencia (Ingreso y Gasto extienden Movimiento; todos los modelos extienden BaseModel y los controladores base extienden Controller) y polimorfismo (getTipo(), getSigno() y calcularImpactoBalance() en Ingreso y Gasto).

**●** **Seguridad en el código:** ninguna consulta concatena datos del usuario; toda consulta de lectura, edición o modificación incluye la condición del usuario propietario (directa o a través de la cadena rubro → categoría → usuario); todo formulario que modifica datos incluye y valida el token CSRF; los movimientos no disponen de operaciones de eliminación (DELETE) por motivos de seguridad, trazabilidad e integridad referencial entre entidades, permitiéndose únicamente su registro, consulta y modificación por el usuario propietario; toda salida a pantalla se escapa; toda página interna verifica la sesión antes de procesar datos.

**●** **Comentarios:** cada clase, método y sección principal lleva comentario; el script SQL de creación de la base de datos está documentado (RNF-20).

### 3.2 Reglas de documentación

● Los documentos del proyecto (SRS, PAC, informes de pruebas) usan los mismos nombres de módulos, historias y requisitos del SRS para mantener la trazabilidad.

● Todo documento indica versión, fecha y responsable de la última modificación.

● Los cambios en los requisitos se reflejan en el SRS y en los casos de prueba afectados antes de continuar con la programación.

● El alcance del tablero de seguimiento debe coincidir con el del SRS: una tarea que no esté en el alcance del SRS se marca como «versión futura» o se retira del tablero, y una que se agregue al alcance exige primero actualizar el SRS y el PAC.

### 3.3 Gestión de versiones

● El código se guarda en un repositorio Git con una rama de trabajo por integrante (por ejemplo, la rama karoll para el trabajo de interfaz) y una rama principal estable.

● Ningún cambio llega a la rama principal sin revisión de otro integrante y sin que sus pruebas relacionadas hayan sido ejecutadas.

● Los mensajes de commit describen el módulo y el cambio realizado, y cuando es posible nombran la tarjeta del tablero a la que corresponden (por ejemplo, «Categorías: validar nombre duplicado»).

● Antes de cada entrega parcial se guarda una copia de la base de datos (script SQL exportado).

### 3.4 Métodos de revisión

**●** **Revisión por pares:** cada pieza de código la revisa un integrante distinto de quien la escribió, con la lista de verificación de la sección 5.3. Corresponde a la columna «En revisión» del tablero.

**●** **Inspección documental:** el responsable de documentación y calidad revisa el SRS y el PAC contra la lista de verificación de la sección 5.1.

**●** **Revisión de seguimiento:** reunión corta del equipo en cada entrega parcial para revisar indicadores, defectos abiertos y el estado del tablero.

### 3.5 Seguimiento del trabajo en Trello
El equipo usa un tablero de Trello (finanzas_personales) como herramienta de seguimiento. Cada tarjeta corresponde a una funcionalidad o módulo del sistema (por ejemplo, «Administra categorías» o «Proteger sesiones y rutas»), tiene su lista de tareas, sus integrantes asignados y, cuando aplica, una fecha de entrega. Las tarjetas de la migración a POO llevan el prefijo [POO] y siguen el mismo flujo y la misma definición de aceptado.

| **Columna**  | **Significado**                                                                                                         | **Quién la mueve**  |
|--------------|-------------------------------------------------------------------------------------------------------------------------|---------------------|
| Backlog      | Funcionalidades identificadas que aún no se han planificado                                                             | Líder del proyecto  |
| Por hacer    | Tareas planificadas para el ciclo actual                                                                                | Líder del proyecto  |
| En proceso   | Tareas que el integrante asignado está desarrollando                                                                    | Integrante asignado |
| Por revisar  | Tarea terminada, con su lista de tareas completa, a la espera de un revisor                                             | Integrante asignado |
| En revisión  | Otro integrante hace la revisión por pares y ejecuta los casos de prueba relacionados                                   | Revisor             |
| Por corregir | La revisión o las pruebas encontraron defectos; la tarjeta vuelve al responsable con el defecto registrado (DEF-\_\_\_) | Revisor             |
| Aceptado     | Revisión y pruebas aprobadas, y código integrado a la rama principal                                                    | Revisor             |

**Flujo de una tarjeta.** El recorrido normal es Por hacer → En proceso → Por revisar → En revisión → Aceptado. Si en la revisión o en las pruebas se detecta un defecto, el revisor lo registra con el formato de la sección 7.4 y mueve la tarjeta a «Por corregir». El responsable lo corrige, deja constancia del cambio y la devuelve a «Por revisar». Antes de pasar a «Aceptado», el revisor repite el caso de prueba que falló y los casos relacionados con el módulo (regresión), como exige la sección 7.3.

**Definición de aceptado.**

Una tarjeta pasa a «Aceptado» sólo si se cumple todo lo siguiente:

1\. Todas las tareas de su lista están marcadas.

2\. El código fue revisado por un integrante distinto de quien lo escribió, con la lista de la sección 5.3.

3\. Los casos de prueba relacionados con la tarjeta fueron ejecutados y aprobados (ver la sección 6.5).

4\. Los defectos críticos y altos que se hayan encontrado están cerrados.

5\. Los cambios están integrados a la rama principal.

**Regla de independencia.** Quien está asignado a una tarjeta no puede ser quien la revisa ni quien verifica sus defectos.

**Relación entre las tarjetas y las pruebas.** Cada tarjeta indica los casos de prueba que debe superar, de modo que el avance del tablero alimenta los indicadores de la sección 10: las tarjetas en «Aceptado» cuentan como módulos con pruebas aprobadas. Los defectos se registran en el formato de la sección 7.4 y se les da seguimiento en el tablero, identificados con su código (DEF-001, DEF-002…).

## 4. Aplicación del PAC en el ciclo de desarrollo
| **Etapa**              | **Actividad de calidad**                                                                                                       | **Responsable principal**                          | **Evidencia**                                   |
|------------------------|--------------------------------------------------------------------------------------------------------------------------------|----------------------------------------------------|-------------------------------------------------|
| Planificación          | Definir alcance, criterios de calidad, roles y herramientas de seguimiento                                                     | Julio Casanova                                     | Este PAC aprobado                               |
| Análisis de requisitos | Revisar que las historias y requerimientos sean claros, completos, coherentes y verificables                                   | Julio Casanova y Jaime Ladino                      | Lista de verificación 5.1 diligenciada          |
| Diseño | Revisar el modelo entidad-relación de seis tablas, las relaciones 1:N, el diseño de clases POO (diagrama UML) y los prototipos de interfaz | Laura Isanoa y Karoll Coronado | Lista de verificación 5.2 diligenciada |
| Programación | Aplicar convenciones, revisión por pares y pruebas unitarias de las clases y métodos de validación y cálculo | Juan Manuel Barreiro y Karoll Coronado | Lista de verificación 5.3, commits revisados |
| Pruebas                | Ejecutar los casos de prueba CP-01 a CP-81, registrar resultados y defectos                                                    | Karoll Coronado (tester) con apoyo de Jaime Ladino | Formato de casos de prueba e informe de pruebas |
| Implementación         | Comprobar que la versión se instale y ejecute en Laragon con PHP 8.0 o superior y que el script SQL cree la base correctamente | Laura Isanoa y Juan Manuel Barreiro                | Acta de instalación y copia de la base de datos |
| Mantenimiento          | Revisar cada cambio y repetir las pruebas relacionadas (regresión)                                                             | Todo el equipo                                     | Informe de regresión                            |

## 5. Revisiones e inspecciones
### 5.1 Revisión de requisitos
**Lista de verificación:**

● ¿cada requisito es claro y comprobable?

● ¿Tiene criterio de aceptación?

● ¿Los términos son iguales en todo el documento?

● ¿Cada historia tiene al menos un requerimiento y un caso de prueba?

● ¿se respetan las restricciones (seis tablas, COP, sentencias preparadas, categorías sin monto propio y suma de los rubros de un mes dentro del presupuesto mensual)?

● ¿Los requisitos de arquitectura (POO con los cuatro pilares) son verificables en el código?

**Hallazgos de la revisión inicial del SRS** (registrados como defectos documentales y resueltos en el SRS):

| **Hallazgo**                | **Detalle**                                                                                                                                                                                | **Estado en el SRS vigente**                                                                                                                                                                                                    |
|-----------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Número de tablas | La versión anterior del SRS hablaba de cuatro tablas en un objetivo específico y de cinco en el resumen, la descripción general y las restricciones | Resuelto: el SRS unifica el modelo en seis tablas (usuarios, categorias, rubros, movimientos, historial_presupuesto y recuperacion_contrasena), alineadas con el MER vigente |
| Término rubro y presupuesto | Se usaban “rubros” y “presupuestos” para el mismo concepto, y el alcance mencionaba asignar una categoría a varios rubros | Resuelto: el SRS define «rubro» como subdivisión de una categoría con monto proyectado y periodo, y como único elemento con monto planificado; la categoría solo agrupa y no tiene monto |
| Expiración de sesión        | RNF-05 daba 30 minutos solo como ejemplo                                                                                                                                                   | Resuelto: RNF-05 fija 30 minutos de inactividad; el caso CP-08 es verificable                                                                                                                                              |
| Advertencia del 80 %        | ERF-07.4 de la versión anterior la dejaba como opcional                                                                                                                                    | Resuelto: HU-16 y ERF-08.4 la hacen obligatoria; el caso CP-49 se ejecuta sin condición                                                                                                                                    |
| Modelo de presupuesto | La versión anterior usaba presupuestos por periodo con categorías asignadas (relación N:M), tablas que no existen en el MER vigente | Resuelto: el MER define un presupuesto mensual por usuario y rubros con periodo; se eliminaron presupuestos y presupuesto_categoria |
| Funciones sin requisito | El diseño incluía historial de presupuesto, recuperación de contraseña, perfil, reportes exportables, manuales, CSRF y arquitectura POO sin requisitos en el SRS | Resuelto: se agregaron ERF-01.5, 01.6, 04.4, 08.6, 09.5, el RF-10 y el RNF-19 ampliado, con las historias HU-19 a HU-23 |

**Revisión del SRS actualizado.**

Al comparar la versión vigente del SRS con la versión anterior de este PAC se actualizaron tres aspectos. Primero, la arquitectura: el sistema pasa de PHP estructurado a PHP orientado a objetos con los cuatro pilares de la POO (RNF-19). Segundo, el modelo de datos, que se ajustó al MER de seis tablas: el presupuesto es un monto mensual del usuario, los rubros pertenecen a una categoría y tienen monto proyectado y periodo, los movimientos pertenecen obligatoriamente a un rubro (id_rubro) y se eliminaron las tablas presupuestos y presupuesto_categoria. En consecuencia, la suma de los rubros se valida contra el presupuesto mensual (ERF-06.5), la comparación contra el gasto real y las alertas se calculan por rubro (ERF-08.3 y ERF-08.4), y no se puede eliminar una categoría con rubros ni un rubro con movimientos. Tercero, las funciones nuevas: recuperación de contraseña, perfil, historial del presupuesto, reportes exportables, protección CSRF y manuales del sistema. Los criterios de aceptación siguen siendo verificables; los casos CP-08, CP-11, CP-12, CP-14 a CP-18, CP-28 a CP-44, CP-47, CP-50, CP-54, CP-56 y CP-65 a CP-69 se modificaron, y los nuevos CP-70 a CP-81 cubren estos cambios.

### 5.2 Revisión de diseño

● El modelo de datos incluye las seis tablas (usuarios, categorias, rubros, movimientos, historial_presupuesto y recuperacion_contrasena) con llaves primarias y foráneas; la tabla rubros se vincula a una categoría y es la única con montos planificados; la tabla movimientos se vincula a un rubro (id_rubro obligatorio); y existen restricciones para no repetir el nombre de una categoría de un usuario ni el nombre de un rubro dentro de una categoría.

● La suma de los montos proyectados de los rubros vigentes en un mismo mes se valida en el servidor y no puede superar el presupuesto mensual; no se eliminan categorías que tengan rubros ni rubros que tengan movimientos, y los movimientos nunca se eliminan.

● Cada dato del usuario se vincula a su propietario: categorias, historial_presupuesto y recuperacion_contrasena mediante id_usuario, los rubros a través de su categoría y los movimientos a través de su rubro, lo que permite aislar la información.

● El diseño de clases (diagrama UML) muestra Database, Session, Auth, Csrf, MailService, DocumentCatalog, DocumentService, Router, BaseModel, Controller, Movimiento con Ingreso y Gasto, y las capas de modelos, servicios y controladores POO, e identifica la aplicación de cada pilar de la POO.

● La interfaz tiene menú visible en todas las páginas internas (Inicio, Movimientos, Categorías, Presupuestos, Cerrar sesión) y diseño adaptable.

● Se definió la presentación de ingresos en verde, gastos en rojo, rubros con presupuesto excedido resaltados y advertencia al superar el 80 % del presupuesto del rubro, además de los mensajes de validación junto al campo afectado.

### 5.3 Revisión de código y documentos

● ¿La página verifica la sesión antes de procesar datos?

● ¿Las consultas usan parámetros y se filtran por el usuario propietario?

● ¿Los datos de entrada se validan en el servidor (tipo, formato, longitud, obligatoriedad) y la salida se escapa?

● ¿Todo formulario que modifica datos incluye y valida el token CSRF?

● ¿Los montos se tratan como decimales y se muestran con formato COP?

● ¿La suma de los rubros se valida en el servidor antes de guardar y no supera el presupuesto mensual? ¿Se valida que el rubro del movimiento pertenezca al usuario y que la fecha esté dentro del periodo del rubro?

● ¿Hay confirmación antes de eliminar y mensajes de error sin detalles técnicos?

● ¿El código está comentado y organizado en clases (una por archivo, con autoload), con atributos encapsulados, herencia de las clases base y métodos polimórficos donde corresponde?

● ¿El documento revisado conserva los nombres, versiones y fechas acordados?

## 6. Plan de pruebas
### 6.1 Tipos de pruebas, entorno y estrategia
| **Tipo de prueba** | **Qué se verifica en este proyecto**                                                                                                                          | **Responsable**                                     |
|--------------------|---------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------|
| Unitarias | Clases y métodos aislados de validación (monto, fecha, correo, longitud) y de cálculo (saldo, disponible, porcentaje de ejecución, suma de rubros de un mes, impacto en el balance de Ingreso y Gasto) | Juan Manuel Barreiro, revisadas por Karoll Coronado |
| Integración | Que las vistas, los controladores, los modelos, la sesión y las consultas MySQL trabajen juntos; que la jerarquía categoría → rubro → movimiento se refleje en pantalla; y que el envío de correos y la exportación de reportes funcionen | Karoll Coronado |
| Sistema            | Flujos completos de las 23 historias de usuario frente al SRS                                                                                                 | Karoll Coronado y Jaime Ladino                      |
| Aceptación         | Validación con usuarios potenciales y con el instructor frente a los criterios de aceptación                                                                  | Julio Casanova, con usuarios e instructor           |
| Seguridad | Cifrado de contraseñas, inyección SQL, XSS, CSRF, control de sesión, tokens de recuperación y aislamiento entre usuarios | Karoll Coronado y Juan Manuel Barreiro |
| Rendimiento        | Tiempo de respuesta con volumen de datos y con 10 usuarios concurrentes                                                                                       | Jaime Ladino                                        |

**Entorno de prueba.** Laragon en Windows con Apache, PHP 8.0 o superior y MySQL o MariaDB; navegadores Chrome, Firefox y Edge en sus versiones recientes; un computador, una tablet y un teléfono para las pruebas de diseño adaptable.

**Datos de prueba.** Dos usuarios independientes (usuario A y usuario B), cada uno con sus categorías, rubros y movimientos, para poder verificar el aislamiento de la información. Como presupuesto de referencia se usa un presupuesto mensual de \$1.000.000 con los rubros Mercado \$250.000 y Restaurantes \$150.000 (Alimentación), Bus \$200.000 (Transporte) y Cursos \$200.000 (Educación), todos con periodo del día 1 al último día del mes actual, que suman \$800.000. Un tercer conjunto con 5.000 movimientos de un solo usuario para las pruebas de rendimiento.

**Estrategia.** Las pruebas se ejecutan en tres ciclos:

\(1\) por módulo, a medida que cada uno queda programado.

\(2\) de integración y sistema con todo el sistema armado.

\(3\) de aceptación con usuarios potenciales.

Cada defecto corregido obliga a repetir su caso de prueba y los casos relacionados.

### 6.2 Casos de prueba
Los casos están ordenados por módulo. El estado «Aprobado» indica que el caso se ejecutó con éxito en la versión anterior y debe repetirse como regresión tras la migración a POO; el estado «Pendiente» indica que el caso es nuevo o fue modificado y aún no se ha ejecutado. El estado «Fallido» indica que el resultado obtenido no coincide con el esperado; se registra un defecto en la sección 7.4 y el caso se repite cuando el defecto esté corregido. La columna «Resultado esperado» es el criterio con el que se aprueba cada prueba; al ejecutarla, el tester registra el resultado obtenido y el estado.

**Resumen de los casos por módulo**

| **Sección** | **Módulo** | **Casos de prueba** | **Total** |
|---|---|---|---|
| 6.2.1 | Autenticación y sesión | CP-01 a CP-08, CP-71 a CP-74 | 12 |
| 6.2.2 | Categorías | CP-09 a CP-13 | 5 |
| 6.2.3 | Movimientos | CP-14 a CP-22, CP-65 a CP-68 | 13 |
| 6.2.4 | Filtros de consulta | CP-23 a CP-27 | 5 |
| 6.2.5 | Presupuesto mensual, historial y distribución | CP-28 a CP-36 | 9 |
| 6.2.6 | Rubros | CP-37 a CP-44, CP-69 | 9 |
| 6.2.7 | Cálculos, resumen y reportes | CP-45 a CP-50, CP-75 a CP-76 | 8 |
| 6.2.8 | Seguridad | CP-51 a CP-56, CP-70 | 7 |
| 6.2.9 | Requisitos no funcionales | CP-57 a CP-64 | 8 |
| 6.2.10 | Manuales del sistema | CP-77 a CP-78 | 2 |
| 6.2.11 | Arquitectura orientada a objetos | CP-79 a CP-81 | 3 |
| | **Total** | CP-01 a CP-81 | **81** |

#### 6.2.1 Autenticación y sesión (RF-01, HU-1, HU-2, HU-3, HU-18, HU-19, HU-20)
| **ID** | **Req.** | **Procedimiento y datos de prueba**                                                                                                                        | **Resultado esperado**                                                                                    | **Estado** |
|--------|----------|------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------|------------|
| CP-01  | ERF-01.1 | Registrar usuario con nombre, correo nuevo, contraseña de 8 o más caracteres y confirmación igual                                                          | Se crea el registro en usuarios, se muestra mensaje de éxito y se redirige al inicio de sesión            | Aprobado   |
| CP-02  | ERF-01.1 | Registrar un usuario con un correo ya existente                                                                                                            | Se rechaza con un mensaje claro y no se crea un segundo registro                                          | Aprobado   |
| CP-03  | ERF-01.1 | Intentar registrar con campos vacíos, con correo sin formato válido, con contraseña de 7 caracteres y con confirmación distinta (un intento por cada caso) | Cada caso se rechaza con un mensaje ubicado junto al campo afectado y no se crea la cuenta                | Aprobado   |
| CP-04  | ERF-01.2 | Iniciar sesión con correo y contraseña correctos                                                                                                           | Acceso al panel principal y regeneración del identificador de sesión                                      | Aprobado   |
| CP-05  | ERF-01.2 | Iniciar sesión con un correo inexistente y, por separado, con contraseña errónea                                                                           | En ambos casos aparece el mensaje genérico «Correo o contraseña incorrectos», sin indicar cuál dato falló | Aprobado   |
| CP-06  | ERF-01.3 | Cerrar sesión y luego presionar el botón «atrás» del navegador                                                                                             | La sesión queda destruida y el sistema exige autenticarse de nuevo                                        | Aprobado   |
| CP-07  | ERF-01.4 | Sin sesión iniciada, escribir en la URL cada página interna (inicio, movimientos, categorías, presupuestos)                                                | Todas redirigen al inicio de sesión; el visitante solo accede a registro e inicio de sesión               | Aprobado   |
| CP-08 | RNF-05 | Iniciar sesión, dejarla inactiva más de 30 minutos y luego navegar a otra página | La sesión expira y el sistema solicita iniciar sesión nuevamente | Pendiente |
| CP-71 | ERF-01.5 | Solicitar recuperar la contraseña con un correo registrado y completar el cambio con el enlace recibido | Se envía el correo mediante MailService; en recuperacion_contrasena se guarda solo el hash del token con su expiración; al usarlo se registra la fecha de uso, la nueva contraseña se guarda con password_hash y el inicio de sesión funciona con ella | Pendiente |
| CP-72 | ERF-01.5 | Solicitar la recuperación con un correo inexistente; usar un enlace vencido y un enlace ya utilizado | El mensaje mostrado es el mismo que con un correo registrado; el enlace vencido y el ya utilizado se rechazan y no cambian la contraseña | Pendiente |
| CP-73 | ERF-01.6 | Editar nombre y correo del perfil; luego intentar poner el correo de otro usuario o un correo sin formato válido | Los datos válidos se guardan; el correo duplicado o inválido se rechaza con mensaje junto al campo; cada usuario solo ve y edita su propio perfil | Pendiente |
| CP-74 | ERF-01.6 | Cambiar la contraseña indicando primero una contraseña actual incorrecta y luego la correcta | Con la actual incorrecta se rechaza; con la correcta se guarda cifrada con password_hash y el inicio de sesión funciona con la nueva | Pendiente |

#### 6.2.2 Categorías (RF-02, HU-10)
| **ID** | **Req.**       | **Procedimiento y datos de prueba**                                                                                               | **Resultado esperado**                                                                                   | **Estado** |
|--------|----------------|-----------------------------------------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------|------------|
| CP-09  | ERF-02.1, 02.2 | Crear la categoría «Alimentación» y abrir el listado de categorías                                                                | La categoría se guarda asociada al usuario y aparece en el listado con las opciones de editar y eliminar | Aprobado   |
| CP-10  | ERF-02.1       | Crear «Alimentación» por segunda vez con el mismo usuario; repetir con el usuario B                                               | Para el mismo usuario se rechaza por duplicada; el usuario B sí puede crear una con el mismo nombre      | Aprobado   |
| CP-11 | ERF-02.3 | Cambiar el nombre de una categoría con rubros y movimientos asociados; luego intentar ponerle el nombre de otra categoría propia | El cambio se refleja en sus rubros y movimientos asociados; el nombre duplicado se rechaza | Pendiente |
| CP-12 | ERF-02.4 | Eliminar una categoría que tiene rubros asociados | El sistema impide la eliminación e informa el motivo; no quedan registros huérfanos | Pendiente |
| CP-13  | ERF-02.4       | Eliminar una categoría sin asociaciones, primero cancelando y luego aceptando la confirmación                                     | Al cancelar no se elimina nada; al aceptar se elimina y se muestra confirmación                          | Aprobado   |

#### 6.2.3 Movimientos (RF-03, HU-4 a HU-8)
| **ID** | **Req.**                 | **Procedimiento y datos de prueba**                                                                                                                                                                                                                                                                                     | **Resultado esperado**                                                                                                                                                                                                                                        | **Estado** |
|--------|--------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|------------|
| CP-14 | ERF-03.1 | Registrar un ingreso de \$1.500.000 con fecha, descripción y rubro | Se guarda con tipo «ingreso» asociado al rubro del usuario y aparece en el listado | Pendiente |
| CP-15 | ERF-03.1 | Registrar un gasto de \$35.000 con fecha, descripción y rubro | Se guarda con tipo «gasto» asociado al rubro del usuario y aparece en el listado | Pendiente |
| CP-16  | ERF-03.1                 | Registrar movimientos con monto 0, monto negativo y monto con texto                                                                                                                                                                                                                                                     | Los tres casos se rechazan: el monto debe ser numérico y mayor a cero                                                                                                                                                                                         | Aprobado   |
| CP-17 | ERF-03.1 | Registrar un movimiento sin fecha, con fecha inválida y un movimiento sin rubro | Cada caso se rechaza con mensaje de validación y no se guarda el movimiento | Pendiente |
| CP-18 | ERF-03.1, ERF-09.4 | Registrar un movimiento alterando el identificador de rubro del formulario por uno del usuario B | Se rechaza porque el rubro no pertenece al usuario | Pendiente |
| CP-19  | ERF-03.2                 | Registrar varios movimientos con fechas distintas y abrir el listado                                                                                                                                                                                                                                                    | Se listan solo los del usuario autenticado, del más reciente al más antiguo, con fecha, tipo, categoría, descripción y monto; ingresos y gastos se distinguen visualmente                                                                                     | Aprobado   |
| CP-20  | ERF-03.3                 | Editar el monto de un movimiento existente                                                                                                                                                                                                                                                                              | La edición es la única vía permitida para corregir un movimiento registrado; el formulario carga los datos actuales, se actualizan los datos al guardar y los totales y presupuestos se recalculan                                                            | Aprobado   |
| CP-21  | ERF-03.4                 | Verificar la interfaz del listado de movimientos e intentar enviar una petición directa de eliminación de un movimiento propio                                                                                                                                                                                          | No existe opción de eliminación en la interfaz y cualquier intento de borrado es rechazado por el sistema para preservar la seguridad, trazabilidad e integridad de las relaciones entre entidades; se indica el uso de la edición como único medio de ajuste | Aprobado   |
| CP-22  | ERF-03.3, 03.4, ERF-09.4 | Con el usuario A, cambiar en la URL el identificador de un movimiento por uno del usuario B e intentar editarlo o forzar su borrado                                                                                                                                                                                     | El acceso es denegado y el registro del usuario B no sufre cambios                                                                                                                                                                                            | Aprobado   |
| CP-65 | ERF-03.1 | Registrar un gasto de \$60.000 asociado al rubro «Mercado» (categoría Alimentación) con fecha dentro de su periodo | Se guarda con tipo «gasto» asociado al rubro; aparece en el listado con su categoría y rubro y suma al gastado de «Mercado» | Pendiente |
| CP-66 | ERF-03.1, ERF-09.4 | Intentar guardar, un intento por cada caso: un gasto con fecha fuera del periodo del rubro; un gasto sin rubro; y, alterando el identificador del formulario, un gasto asociado a un rubro del usuario B | Los tres casos se rechazan con mensaje de validación y no se guarda el movimiento | Pendiente |
| CP-67 | ERF-03.1, ERF-03.2, ERF-08.3 | Registrar un ingreso de \$100.000 en el rubro «Mercado» y abrir el listado | Se guarda con tipo «ingreso», se distingue visualmente del gasto y no suma al gastado del rubro | Pendiente |
| CP-68 | ERF-03.3 | Editar un gasto asociado a «Mercado»: cambiar el rubro a «Restaurantes» y, por separado, cambiar la fecha por una fuera del periodo del rubro | El primer cambio se guarda y el gastado de cada rubro se recalcula; el segundo se rechaza y se conserva el valor anterior | Pendiente |

#### 6.2.4 Filtros de consulta (RF-07, HU-9)
| **ID** | **Req.** | **Procedimiento y datos de prueba**                                                  | **Resultado esperado**                                                                                  | **Estado** |
|--------|----------|--------------------------------------------------------------------------------------|---------------------------------------------------------------------------------------------------------|------------|
| CP-23  | ERF-07.1 | Filtrar por un rango de fechas que incluya movimientos dentro y fuera del rango      | Solo se listan los movimientos del rango (extremos incluidos) y los totales corresponden al filtro      | Aprobado   |
| CP-24  | ERF-07.1 | Poner la fecha final anterior a la inicial; luego indicar solo una de las dos fechas | Con fechas invertidas aparece un mensaje de error; con una sola fecha se filtra desde o hasta esa fecha | Aprobado   |
| CP-25  | ERF-07.2 | Filtrar por tipo: todos, ingreso y gasto                                             | Por defecto se muestran todos; cada opción muestra solo su tipo, con sus totales                        | Aprobado   |
| CP-26  | ERF-07.3 | Filtrar por una categoría específica                                                 | Solo se listan los movimientos de esa categoría y los totales se actualizan                             | Aprobado   |
| CP-27  | ERF-07.3 | Combinar fecha, tipo y categoría; luego usar la opción de limpiar filtros            | Los filtros se aplican en conjunto (intersección); al limpiar vuelve el listado completo                | Aprobado   |

#### 6.2.5 Presupuesto mensual, historial y distribución (RF-04, RF-05, HU-11, HU-12, HU-21)
| **ID** | **Req.**       | **Procedimiento y datos de prueba**                                                                                                                                                                                                                         | **Resultado esperado**                                                                                                                                                                           | **Estado** |
|--------|----------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|------------|
| CP-28 | ERF-04.1, 04.2 | Definir el presupuesto mensual de \$1.000.000 y abrir el módulo de presupuesto | Se guarda en el perfil del usuario (usuarios.presupuesto_mensual) y se muestra con el total distribuido y el monto por distribuir | Pendiente |
| CP-29 | ERF-04.1 | Definir el presupuesto mensual con monto 0, con monto negativo y con texto | Los tres casos se rechazan con mensaje de validación | Pendiente |
| CP-30 | ERF-04.3, 04.4 | Con un presupuesto mensual de \$1.000.000, modificarlo a \$1.200.000 y consultar el historial | Se actualiza el presupuesto y se crea un registro en historial_presupuesto con el presupuesto anterior (\$1.000.000), el nuevo (\$1.200.000) y la fecha del cambio | Pendiente |
| CP-31 | ERF-04.4, ERF-09.4 | Guardar el presupuesto mensual con el mismo monto; luego abrir el historial con el usuario A y con el usuario B y buscar opciones para editar o eliminar registros | Con el mismo monto no se crea registro; cada usuario ve solo su historial, del más reciente al más antiguo, y los registros no se pueden editar ni eliminar | Pendiente |
| CP-32 | ERF-05.1 | Con rubros ya creados: Mercado \$250.000 y Restaurantes \$150.000 (Alimentación), Bus \$200.000 (Transporte) y Cursos \$200.000 (Educación), abrir la distribución de un presupuesto mensual de \$1.000.000; luego crear en Educación el rubro «Libros» por \$200.000 | Con rubros por \$800.000 se muestran \$800.000 asignados y \$200.000 por distribuir; tras crear «Libros» se muestran \$1.000.000 asignados y \$0 por distribuir, nunca un valor negativo | Pendiente |
| CP-33 | ERF-04.2, 06.2 | Abrir el detalle del presupuesto con las categorías Alimentación, Transporte y Educación y sus rubros | Se listan las categorías con sus rubros, monto proyectado y periodo; cada categoría muestra la suma de sus rubros solo como dato informativo, sin presupuesto ni porcentaje de ejecución propios | Pendiente |
| CP-34 | ERF-06.1, ERF-04.1 | Con un usuario nuevo que no ha definido su presupuesto mensual, intentar crear un rubro | Se rechaza e indica que primero debe definir su presupuesto mensual | Pendiente |
| CP-35 | ERF-04.3 | Modificar el presupuesto mensual de un usuario con movimientos registrados, sin que el nuevo monto quede por debajo de la suma de sus rubros | Se aplican las mismas validaciones de la definición, se registra el cambio en el historial y las comparaciones contra el gasto real se recalculan | Pendiente |
| CP-36 | ERF-06.5 | Con los rubros Mercado (\$250.000) y Cursos (\$200.000) en el mismo mes, crear un rubro nuevo de \$600.000 cuyo periodo coincide con ese mes y, por separado, uno de \$600.000 en un mes sin otros rubros | El primero se rechaza porque la suma del mes (\$1.050.000) supera el presupuesto mensual de \$1.000.000; el segundo se acepta porque la suma se valida mes a mes | Pendiente |

#### 6.2.6 Rubros (RF-06, HU-13, HU-14)
| **ID** | **Req.**                             | **Procedimiento y datos de prueba**                                                                                                                                                                                                                                                 | **Resultado esperado**                                                                                                                                                                                                                                                            | **Estado** |
|--------|--------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|------------|
| CP-37 | ERF-06.1, 06.2 | Con el presupuesto mensual de \$1.000.000 y la categoría Alimentación, crear los rubros «Mercado» por \$250.000 y «Restaurantes» por \$150.000 con su periodo (fecha de inicio y de fin) y abrir el listado de rubros | Se guardan dos registros en rubros vinculados a esa categoría; el listado muestra nombre, monto proyectado y periodo de cada uno, y el monto aún por distribuir | Pendiente |
| CP-38 | ERF-06.1, 06.5 | Con rubros ya creados que suman \$800.000 en el mes (Mercado \$250.000, Restaurantes \$150.000, Bus \$200.000 y Cursos \$200.000), crear un rubro nuevo de \$300.000 (suma \$1.100.000) y, por separado, de \$200.000 (suma \$1.000.000) | Con \$300.000 no se guarda ningún cambio y se muestra el mensaje «La suma de los rubros (\$1.100.000) supera el presupuesto mensual (\$1.000.000) por \$100.000.»; con \$200.000 se guarda, porque una suma igual es válida | Pendiente |
| CP-39 | ERF-06.1 | Intentar crear rubros con nombre vacío, con monto 0, con monto negativo o con texto, con fecha de fin anterior a la de inicio y con un nombre ya usado en la misma categoría (un intento por cada caso) | Cada caso se rechaza con un mensaje de validación junto al campo afectado y no se crea el rubro | Pendiente |
| CP-40 | ERF-06.1, ERF-09.4 | Con el usuario A, alterando los identificadores del formulario o de la URL, intentar crear un rubro en una categoría del usuario B | El intento se rechaza porque la categoría debe pertenecer al usuario | Pendiente |
| CP-41 | ERF-06.3, 06.5 | Con rubros que suman \$800.000 en un presupuesto mensual de \$1.000.000, editar «Mercado» a \$500.000 (suma \$1.050.000) y, por separado, a \$450.000 (suma \$1.000.000); luego cambiar el nombre de un rubro | Con \$500.000 el cambio no se guarda, se conserva el valor anterior y se muestra el mensaje de error; con \$450.000 se guarda; el cambio de nombre se guarda | Pendiente |
| CP-42  | ERF-06.3, 06.4, ERF-09.4             | Con el usuario A, cambiar en la URL el identificador de un rubro por uno del usuario B e intentar editarlo y eliminarlo                                                                                                                                                             | Acceso denegado en ambos casos y el rubro del usuario B no sufre cambios                                                                                                                                                                                                          | Aprobado   |
| CP-43 | ERF-06.4 | Eliminar el rubro «Restaurantes» (sin movimientos asociados), primero cancelando la confirmación y luego aceptándola | Al cancelar no se elimina nada; al aceptar se elimina solo el rubro y el monto por distribuir aumenta en su monto proyectado | Pendiente |
| CP-44 | ERF-04.3, 06.5 | Con un presupuesto mensual de \$1.000.000 y rubros que suman \$800.000, intentar bajarlo a \$700.000 y, por separado, a \$800.000 | Con \$700.000 se rechaza porque el nuevo monto es menor que la suma de los rubros y se conserva el anterior; con \$800.000 se acepta y queda registrado en el historial | Pendiente |
| CP-69 | ERF-06.4, ERF-02.4, RNF-09 | Con dos gastos asociados al rubro «Restaurantes», intentar eliminar el rubro y luego intentar borrarlo directamente en la base de datos | La aplicación impide la eliminación e informa el motivo; la llave foránea de movimientos.id_rubro impide el borrado directo; los dos gastos permanecen sin registros huérfanos | Pendiente |

#### 6.2.7 Cálculos, resumen y reportes (RF-08, HU-15, HU-16, HU-17, HU-22)
| **ID** | **Req.**       | **Procedimiento y datos de prueba**                                                                                                                                                                                                                                                                  | **Resultado esperado**                                                                                                                                                                                                                                     | **Estado** |
|--------|----------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|------------|
| CP-45  | ERF-08.1, 08.2 | Registrar un ingreso de \$2.000.000 y tres gastos de \$50.000, \$70.000 y \$80.000                                                                                                                                                                                                                   | Total de ingresos \$2.000.000, total de gastos \$200.000 y saldo \$1.800.000                                                                                                                                                                               | Aprobado   |
| CP-46  | ERF-08.2       | Registrar gastos mayores que los ingresos del periodo                                                                                                                                                                                                                                                | El saldo se muestra negativo y resaltado                                                                                                                                                                                                                   | Aprobado   |
| CP-47 | ERF-08.3 | Con el rubro «Mercado» de \$300.000, registrar gastos de \$120.000 y \$60.000 asociados al rubro dentro de su periodo, intentar registrar un gasto de \$40.000 con fecha fuera del periodo y registrar un ingreso de \$100.000 en el mismo rubro | Mercado: gastado \$180.000 (no cuentan el ingreso ni el gasto rechazado), disponible \$120.000 y ejecución 60 % | Pendiente |
| CP-48  | ERF-08.4       | Rubro con presupuesto \$200.000 y gastos del periodo asociados a él por \$250.000                                                                                                                                                                                                                    | El rubro se resalta (por ejemplo, en rojo), se muestra el valor excedido de \$50.000 y la ejecución es 125 %                                                                                                                                               | Aprobado   |
| CP-49  | ERF-08.4       | Rubro con presupuesto \$100.000 y gastos asociados a él por \$85.000                                                                                                                                                                                                                                 | Se muestra un indicador de advertencia por superar el 80 % del presupuesto del rubro, sin marcarlo como excedido                                                                                                                                           | Aprobado   |
| CP-50 | ERF-08.5 | Abrir el panel principal con datos de los usuarios A y B | Se muestran, solo del usuario autenticado, ingresos, gastos, saldo del mes actual, últimos movimientos, estado del presupuesto mensual y de los rubros vigentes, y gráficos básicos | Pendiente |
| CP-75 | ERF-08.6 | Con movimientos de varias categorías en un periodo, generar el reporte por categoría con los usuarios A y B | El reporte muestra el gasto por categoría del periodo y su total coincide con los gastos del listado; incluye solo los datos del usuario autenticado | Pendiente |
| CP-76 | ERF-08.6 | Exportar el mismo reporte en CSV y en PDF | Ambos archivos se descargan o imprimen con la misma información que la pantalla; no hay otros formatos disponibles; la exportación se gestiona desde CategoryReportService y CategoryReportController (CSV con BOM UTF-8 y vista imprimible PDF) | Pendiente |

#### 6.2.8 Seguridad (RF-09, HU-18, RNF-01 a RNF-05)
| **ID** | **Req.**         | **Procedimiento y datos de prueba**                                                                             | **Resultado esperado**                                                                                                                      | **Estado** |
|--------|------------------|-----------------------------------------------------------------------------------------------------------------|---------------------------------------------------------------------------------------------------------------------------------------------|------------|
| CP-51  | ERF-09.1, RNF-02 | Registrar un usuario y consultar la tabla usuarios directamente en la base de datos                             | La contraseña está almacenada como hash generado con password_hash y nunca en texto plano; el inicio de sesión funciona con password_verify | Aprobado   |
| CP-52  | ERF-09.2, RNF-03 | Escribir ' OR '1'='1 en el correo del inicio de sesión y en los campos de descripción y filtros                 | El texto se trata como dato: no hay acceso indebido, no se altera la consulta y no aparece error SQL                                        | Aprobado   |
| CP-53  | ERF-09.3, RNF-03 | Registrar un movimiento con la descripción \<script\>alert(1)\</script\> y abrir el listado                     | El texto se muestra escapado como texto plano y el script no se ejecuta                                                                     | Aprobado   |
| CP-54 | ERF-09.4, HU-18 | Con el usuario A, cambiar en la URL los identificadores de categoría, rubro y movimiento por los del usuario B | Acceso denegado en todos los casos y ningún dato ajeno se muestra ni se modifica | Pendiente |
| CP-55  | RNF-11           | Detener el servicio de MySQL o forzar un error y abrir una página                                               | Se muestra un mensaje claro sin exponer detalles técnicos ni consultas SQL                                                                  | Aprobado   |
| CP-56 | ERF-09.2 | Revisión de código: inspeccionar todas las consultas de las clases de acceso a datos | Ninguna consulta concatena datos del usuario; todas usan parámetros (sentencias preparadas o llamadas a procedimientos almacenados con parámetros, mediante PDO) | Pendiente |
| CP-70 | ERF-09.5, RNF-03 | Enviar un formulario que modifica datos (por ejemplo, editar un rubro) sin token, con un token alterado y con el token de otra sesión | Los tres casos se rechazan sin modificar datos; con el token válido de la sesión la petición se procesa | Pendiente |

#### 6.2.9 Requisitos no funcionales (rendimiento, usabilidad, portabilidad y robustez)
| **ID** | **Req.**               | **Procedimiento y datos de prueba**                                                                                                                                              | **Resultado esperado**                                                                                                                                                      | **Estado** |
|--------|------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------|------------|
| CP-57  | RNF-06, RNF-07         | Cargar 5.000 movimientos de un usuario y abrir el listado, aplicar filtros y abrir el panel resumen                                                                              | Cada operación responde en menos de 2 segundos                                                                                                                              | Aprobado   |
| CP-58  | RNF-08                 | Usar el sistema con 10 usuarios al mismo tiempo registrando y consultando movimientos                                                                                            | Sin errores, sin mezcla de datos entre usuarios y con tiempos de respuesta dentro de lo definido                                                                            | Aprobado   |
| CP-59  | RNF-14                 | Abrir todas las páginas en computador, tablet y teléfono                                                                                                                         | El contenido se adapta sin desbordes, el menú es visible y todo es legible y utilizable                                                                                     | Aprobado   |
| CP-60  | RNF-17                 | Repetir los flujos principales en Chrome, Firefox y Edge                                                                                                                         | El comportamiento y la presentación son equivalentes en los tres navegadores                                                                                                | Aprobado   |
| CP-61  | RNF-15, RNF-16         | Revisar la presentación de montos, colores y confirmaciones en todas las páginas                                                                                                 | Los montos aparecen en COP con separador de miles (por ejemplo, \$1.000.000); ingresos en verde y gastos en rojo; contraste legible; confirmación antes de cada eliminación | Aprobado   |
| CP-62  | RNF-13                 | Pedir a tres personas que nunca usaron el sistema que se registren, creen una categoría y registren su primer movimiento sin tutorial                                            | Cada persona lo logra en menos de 5 minutos                                                                                                                                 | Aprobado   |
| CP-63  | RNF-21                 | Registrar categorías y descripciones con tildes y la letra ñ (por ejemplo, «Educación», «Niños»)                                                                                 | Se guardan y se muestran correctamente, sin caracteres alterados                                                                                                            | Aprobado   |
| CP-64  | RNF-09, RNF-10, RNF-12 | Intentar borrar directamente en la base de datos una categoría referenciada; guardar montos con decimales; exportar la base con HeidiSQL o phpMyAdmin y restaurarla en otra base | Las llaves foráneas impiden registros huérfanos; no hay errores de redondeo; la copia restaurada conserva todos los datos                                                   | Aprobado   |

#### 6.2.10 Manuales del sistema (RF-10, HU-23)
| **ID** | **Req.** | **Procedimiento y datos de prueba** | **Resultado esperado** | **Estado** |
|--------|----------|------------|------------|------------|
| CP-77 | ERF-10.1 | Con sesión iniciada abrir la sección de manuales; sin sesión, escribir la URL | Con sesión se lista cada manual con su nombre y formato; sin sesión se redirige al inicio de sesión | Pendiente |
| CP-78 | ERF-10.2 | Abrir y descargar un manual; verificar la interfaz e intentar subir, modificar o eliminar un documento, o pedir por URL un archivo fuera de la carpeta de manuales | El manual se abre o descarga correctamente; no existen opciones de subir, modificar ni eliminar y cualquier intento o ruta ajena se rechaza | Pendiente |

#### 6.2.11 Arquitectura orientada a objetos (RNF-18, RNF-19)
| **ID** | **Req.** | **Procedimiento y datos de prueba** | **Resultado esperado** | **Estado** |
|--------|----------|------------|------------|------------|
| CP-79 | RNF-19 | Revisión de código: inspeccionar la estructura de clases | Existe una clase por entidad principal en su propio archivo con autoload PSR-4; Movimiento, BaseModel y Controller son abstractas y no se pueden instanciar; Ingreso y Gasto extienden Movimiento; los modelos extienden BaseModel y los controladores base extienden Controller; los atributos son privados o protegidos con getters y setters; los servicios encapsulan reglas de negocio y reportes bajo App\Services | Pendiente |
| CP-80 | ERF-08.2, RNF-19 | Prueba unitaria: crear un Ingreso de \$2.000.000 y tres Gasto (\$50.000, \$70.000 y \$80.000), sumar calcularImpactoBalance() de cada uno e intentar instanciar Movimiento directamente | Los impactos son +\$2.000.000, −\$50.000, −\$70.000 y −\$80.000, con saldo de \$1.800.000; instanciar Movimiento produce un error | Pendiente |
| CP-81 | RNF-18, RNF-19 | Cambiar las credenciales de la base de datos y del correo solo en el archivo .env y revisar que el código no las contenga | La aplicación funciona con las nuevas credenciales sin modificar el código; no hay credenciales escritas en las clases | Pendiente |

### 6.3 Criterios de aceptación
El sistema se considerará listo para la entrega cuando se cumpla todo lo siguiente:

● El 100 % de los casos de prueba de prioridad crítica (autenticación, aislamiento de datos, seguridad y cálculos presupuestales) está aprobado.

● Al menos el 95 % del total de casos ejecutados está aprobado.

● No quedan defectos críticos ni altos abiertos.

● Cada una de las 23 historias de usuario tiene al menos un caso de prueba aprobado (ver matriz de trazabilidad en la sección 6.5).

● Los usuarios potenciales y el instructor validan que el sistema es pertinente y fácil de usar.

### 6.4 Formato de ejecución de casos de prueba

Cada caso de la sección 6.2 se ejecuta y se registra con este formato. El procedimiento y el resultado esperado se definen antes de ejecutar; el tester completa solo las últimas cuatro columnas.

**Estados de un caso de prueba**

| **Estado** | **Significado** |
|------------|-----------------|
| Pendiente | El caso es nuevo, fue modificado o aún no se ha ejecutado en el ciclo actual |
| Aprobado | El resultado obtenido coincide con el resultado esperado |
| Fallido | El resultado obtenido no coincide con el esperado; se registra un defecto en la sección 7.4 y el caso se repite cuando el defecto esté corregido |

**Formato de ejecución**

| **ID** | **Req.** | **Procedimiento y datos de prueba** | **Resultado esperado** | **Resultado obtenido** | **Fecha** | **Responsable** | **Estado** |
|--------|----------|-------------------------------------|------------------------|------------------------|-----------|-----------------|------------|
| CP-__ | | | | | AAAA-MM-DD | | Pendiente / Aprobado / Fallido |
| CP-__ | | | | | AAAA-MM-DD | | Pendiente / Aprobado / Fallido |

**Resumen del ciclo de pruebas** (alimenta los indicadores de la sección 10)

| **Ciclo** | **Fecha** | **Casos ejecutados** | **Aprobados** | **Fallidos** | **Pendientes** | **Defectos registrados** | **% aprobados** | **Avance (ejecutados ÷ 81)** |
|-----------|-----------|----------------------|---------------|--------------|----------------|--------------------------|-----------------|------------------------------|
| 1 | | | | | | | | |
| 2 | | | | | | | | |
| 3 | | | | | | | | |

### 6.5 Matriz de trazabilidad: historias de usuario y casos de prueba

Vincula cada una de las 23 historias de usuario (HU) del SRS con los requerimientos funcionales (ERF) que la implementan y con los casos de prueba (CP) de la sección 6.2 que la verifican. Una historia se considera verificada cuando al menos uno de sus casos está en estado Aprobado (sección 6.3). El criterio es la cobertura: las 23 historias tienen al menos un caso de prueba.

| **HU** | **Historia de usuario** | **Requerimientos** | **Casos de prueba** | **Total** |
|--------|-------------------------|--------------------|---------------------|-----------|
| HU-1 | Registro de usuario | ERF-01.1, ERF-09.1 | CP-01, CP-02, CP-03, CP-51 | 4 |
| HU-2 | Inicio de sesión | ERF-01.2, RNF-05 | CP-04, CP-05, CP-08 | 3 |
| HU-3 | Cierre de sesión | ERF-01.3, ERF-01.4 | CP-06, CP-07 | 2 |
| HU-4 | Registrar ingresos | ERF-03.1 | CP-14, CP-16, CP-17, CP-18, CP-65, CP-66, CP-67 | 7 |
| HU-5 | Registrar gastos | ERF-03.1 | CP-15, CP-16, CP-17, CP-18, CP-65, CP-66 | 6 |
| HU-6 | Consultar movimientos | ERF-03.2 | CP-19, CP-67 | 2 |
| HU-7 | Editar movimientos | ERF-03.3 | CP-20, CP-22, CP-68 | 3 |
| HU-8 | Restricción de eliminación de movimientos | ERF-03.4 | CP-21, CP-22 | 2 |
| HU-9 | Filtrar movimientos | ERF-07.1 a 07.3 | CP-23, CP-24, CP-25, CP-26, CP-27 | 5 |
| HU-10 | Gestionar categorías | ERF-02.1 a 02.4 | CP-09, CP-10, CP-11, CP-12, CP-13, CP-69 | 6 |
| HU-11 | Definir presupuesto mensual | ERF-04.1, ERF-04.2 | CP-28, CP-29, CP-33, CP-34 | 4 |
| HU-12 | Modificar presupuesto mensual | ERF-04.3 | CP-30, CP-35, CP-44 | 3 |
| HU-13 | Definir rubros con presupuesto dentro de una categoría | ERF-05.1, ERF-06.1, ERF-06.2, ERF-06.5 | CP-32, CP-34, CP-36, CP-37, CP-38, CP-39, CP-40, CP-44 | 8 |
| HU-14 | Editar y eliminar rubros | ERF-06.3, ERF-06.4 | CP-41, CP-42, CP-43, CP-69 | 4 |
| HU-15 | Comparar presupuesto contra gasto real por rubro | ERF-08.3 | CP-47, CP-67 | 2 |
| HU-16 | Alerta de presupuesto de rubro excedido | ERF-08.4 | CP-48, CP-49 | 2 |
| HU-17 | Resumen financiero | ERF-08.1, ERF-08.2, ERF-08.5 | CP-45, CP-46, CP-50, CP-80 | 4 |
| HU-18 | Protección de mi información | ERF-09.2 a 09.5, RNF-02, RNF-03, RNF-05 | CP-08, CP-18, CP-22, CP-31, CP-40, CP-42, CP-51, CP-52, CP-53, CP-54, CP-56, CP-70 | 12 |
| HU-19 | Recuperar contraseña | ERF-01.5 | CP-71, CP-72 | 2 |
| HU-20 | Gestionar perfil | ERF-01.6 | CP-73, CP-74 | 2 |
| HU-21 | Consultar el historial de cambios del presupuesto | ERF-04.4 | CP-30, CP-31 | 2 |
| HU-22 | Generar y exportar reportes | ERF-08.6 | CP-75, CP-76 | 2 |
| HU-23 | Consultar manuales del sistema | ERF-10.1, ERF-10.2 | CP-77, CP-78 | 2 |

**Casos que verifican requisitos no funcionales.** No se asocian a una historia concreta, sino a los RNF del SRS.

| **Caso de prueba** | **Requisito no funcional** |
|--------------------|----------------------------|
| CP-55 | RNF-11 |
| CP-57 | RNF-06, RNF-07 |
| CP-58 | RNF-08 |
| CP-59 | RNF-14 |
| CP-60 | RNF-17 |
| CP-61 | RNF-15, RNF-16 |
| CP-62 | RNF-13 |
| CP-63 | RNF-21 |
| CP-64 | RNF-09, RNF-10, RNF-12 |
| CP-79 | RNF-19 |
| CP-81 | RNF-18, RNF-19 |

**Verificación de cobertura.** Historias con al menos un caso de prueba: 23 de 23 (100 %). Los 81 casos de prueba (CP-01 a CP-81) quedan asociados a una historia de usuario o a un requisito no funcional.

## 7. Gestión de defectos
### 7.1 Registro y priorización
Todo defecto detectado en una prueba, revisión o validación se registra en el formato de la sección 7.4 con un identificador único (DEF-001, DEF-002…), el caso de prueba o revisión que lo detectó, los pasos para reproducirlo, el resultado obtenido frente al esperado y evidencia (captura de pantalla). Se prioriza según su severidad:

| **Severidad** | **Descripción**                                                | **Ejemplos en este proyecto**                                                                             | **Plazo de corrección**             |
|---------------|----------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------|-------------------------------------|
| Crítica       | Compromete datos, seguridad o impide usar el sistema           | Un usuario ve datos de otro; contraseña en texto plano; inyección SQL posible; no se puede iniciar sesión | Antes de continuar con otras tareas |
| Alta          | Una función principal produce un resultado incorrecto          | Saldo o ejecución presupuestal mal calculados; categoría con movimientos que se puede eliminar            | Antes de la siguiente entrega       |
| Media         | Una función secundaria falla o hay una validación incompleta   | Mensaje de error ausente; filtro combinado que no limpia                                                  | Antes de la entrega final           |
| Baja          | Problema visual o de redacción sin efecto en el funcionamiento | Color con poco contraste; texto mal escrito                                                               | Cuando haya disponibilidad          |

### 7.2 Asignación y corrección
El responsable de calidad asigna cada defecto según su origen: interfaz y presentación a Karoll Coronado; lógica PHP y cálculos a Juan Manuel Barreiro; base de datos, llaves e índices a Laura Isanoa; requisitos a Julio Casanova; documentos a Jaime Ladino. Quien corrige deja constancia del cambio realizado y la rama o commit donde se encuentra.

### 7.3 Verificación y repetición de pruebas
Un defecto avanza por los estados **Nuevo, Asignado, En corrección, Corregido, Verificado y Cerrado**. Si al repetir la prueba el problema persiste, pasa a **Reabierto**. Para cerrarlo, el tester repite el caso de prueba que lo detectó y los casos relacionados con el módulo, para comprobar que el problema se resolvió sin afectar otras funciones.

El defecto documental identificado en la revisión inicial (DEF-001) está registrado en la bitácora de la sección 7.4.

### 7.4 Formato de registro de defectos

 El identificador es único y consecutivo (DEF-001, DEF-002…). La severidad se asigna según la tabla de la sección 7.1 y el estado sigue el ciclo de la sección 7.3: Nuevo, Asignado, En corrección, Corregido, Verificado y Cerrado; si al repetir la prueba el problema persiste, pasa a Reabierto.

| **Campo** | **Contenido** |
|-----------|---------------|
| ID del defecto | DEF-___ |
| Fecha de detección | AAAA-MM-DD |
| Detectado por | Nombre de quien lo encontró |
| Origen | Caso de prueba (CP-__) o revisión (5.1, 5.2 o 5.3) que lo detectó |
| Módulo o requisito afectado | Por ejemplo, RF-03 / ERF-03.1 |
| Descripción | Qué falla, explicado en una o dos frases |
| Pasos para reproducirlo | 1. … 2. … 3. … |
| Resultado obtenido | Lo que hizo el sistema |
| Resultado esperado | Lo que debía hacer según el caso de prueba o el SRS |
| Severidad | Crítica / Alta / Media / Baja |
| Responsable de la corrección | Según la asignación de la sección 7.2 |
| Rama o commit de la corrección | Se completa al corregir |
| Evidencia | Captura de pantalla o archivo adjunto |
| Estado | Nuevo / Asignado / En corrección / Corregido / Verificado / Cerrado / Reabierto |
| Fecha de cierre | AAAA-MM-DD, después de repetir el caso que lo detectó y los casos relacionados con el módulo |

**Bitácora de defectos.** Resumen consolidado de todos los defectos del proyecto.

| **ID** | **Fecha** | **Origen** | **Descripción** | **Severidad** | **Responsable** | **Estado** |
|--------|-----------|------------|-----------------|---------------|-----------------|------------|
| DEF-001 | | Revisión 5.1 | El SRS indicaba cuatro tablas en un objetivo específico y cinco en el resto del documento, y usaba «rubros» y «presupuestos» para el mismo concepto. Corregido en el SRS (seis tablas y término «rubro» definido) | Media | Julio Casanova | Corregido |
| DEF-002 | | | | | | |
| DEF-003 | | | | | | |

## 8. Roles y responsabilidades
| **Integrante**                  | **Rol en el proyecto**                      | **Responsabilidades de calidad**                                                                                                                                       |
|---------------------------------|---------------------------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Julio Andrés Casanova Ramírez   | Analista de requerimientos y líder          | Mantener el PAC y el SRS actualizados, aprobar cambios de requisitos, coordinar el seguimiento de indicadores y de defectos abiertos                                   |
| Juan Manuel Barreiro Polo       | Desarrollador back-end                      | Programar según los estándares, escribir y ejecutar las pruebas unitarias de las clases y métodos PHP, corregir defectos de lógica, sesiones, seguridad y cálculos            |
| Laura Daniela Isanoa Estrada    | Diseñadora de base de datos                 | Garantizar el modelo de seis tablas, llaves, restricciones e índices; documentar el script SQL; verificar copias de respaldo y restauración                            |
| Karoll Nikol Coronado Bermeo    | Desarrolladora front-end y tester           | Implementar una interfaz que cumpla los requisitos de usabilidad; diseñar y ejecutar los casos de prueba; documentar resultados y comunicar defectos                   |
| Jaime Andrés Ladino Montealegre | Documentación, soporte y control de calidad | Verificar el cumplimiento de los criterios de calidad, apoyar la ejecución de pruebas, registrar y hacer seguimiento a los defectos, mantener los registros e informes |
| José de Jesús Motta Vargas      | Instructor (cliente que valida)             | Revisar el avance, validar los entregables y aprobar el cumplimiento de los criterios de aceptación                                                                    |
| Usuarios potenciales            | Validadores                                 | Participar en las pruebas de aceptación y de usabilidad (CP-62)                                                                                                        |

Una misma persona puede cumplir varios roles, pero **nadie aprueba su propio trabajo**: el código lo revisa otro integrante y los defectos los verifica quien no los corrigió.

## 9. Aseguramiento frente a control de calidad
| **Aspecto**           | **Aseguramiento de calidad (QA) en este proyecto**                                               | **Control de calidad (QC) en este proyecto**                                        |
|-----------------------|--------------------------------------------------------------------------------------------------|-------------------------------------------------------------------------------------|
| Enfoque               | Los procesos del equipo para prevenir problemas                                                  | El producto, para encontrar defectos                                                |
| Actividades           | Estándares de código, revisión por pares, listas de verificación, control de versiones, este PAC | Ejecución de los casos CP-01 a CP-81, inspección de código, validación con usuarios |
| Pregunta clave        | ¿Estamos siguiendo un proceso adecuado?                                                          | ¿El sistema cumple los criterios de aceptación?                                     |
| Responsable principal | Julio Casanova y Jaime Ladino                                                                    | Karoll Coronado y Jaime Ladino                                                      |

Ambos enfoques se complementan: el aseguramiento ayuda a prevenir defectos con buenos procesos y el control detecta los que aún existen en el producto.

## 10. Indicadores de seguimiento
| **Indicador**                             | **Fórmula**                                                  | **Meta**                                    | **Frecuencia**             |
|-------------------------------------------|--------------------------------------------------------------|---------------------------------------------|----------------------------|
| Defectos encontrados por ciclo de pruebas | Cantidad de defectos registrados en el ciclo                 | Tendencia decreciente entre ciclos          | Cada ciclo                 |
| Porcentaje de pruebas aprobadas           | (Casos aprobados ÷ casos ejecutados) × 100                   | 100 %                          | Cada ciclo                 |
| Avance de ejecución de pruebas            | (Casos ejecutados ÷ 81 casos planificados) × 100             | 100 % (81/81 ejecutados)                   | Semanal                    |
| Defectos críticos y altos pendientes      | Número de defectos críticos y altos sin cerrar               | 0                                | Semanal                    |
| Tiempo promedio de corrección             | Promedio de días entre el registro y el cierre de un defecto | Menos de 3 días en severidad crítica y alta | Cada ciclo                 |
| Requisitos con prueba verificable         | (Historias con al menos un caso de prueba ÷ 23) × 100        | 100 %                                       | Una vez, al aprobar el PAC |
| Defectos reabiertos                       | Defectos que fallaron al repetir la prueba                   | 0 al cierre                                 | Cada ciclo                 |

## 11. Registros e informes
### 11.1 Formatos de pruebas
Se usan los formatos de las secciones 6.4 y 7.4: el formato de casos de prueba (con el resultado obtenido, fecha, responsable y estado) y el formato de registro de defectos. Se almacenan junto con la documentación del proyecto en una carpeta compartida por el equipo.

### 11.2 Informes de resultados

**●** **Informe de pruebas por ciclo:** casos ejecutados, aprobados y fallidos, defectos encontrados y estado de los indicadores. Lo elabora el tester y lo revisa el responsable de calidad.

**●** **Informe de regresión:** casos repetidos después de corregir defectos o modificar un módulo.

**●** **Informe final de calidad:** consolidado de los tres ciclos, comparación con los criterios de aceptación de la sección 6.3 y recomendación de entrega, para el instructor.

### 11.3 Evidencias
Capturas de pantalla de cada prueba relevante (en los tres navegadores y en tres tamaños de pantalla cuando aplique), exportación de la base de datos antes de cada entrega, resultados de las pruebas de rendimiento y de seguridad, actas de las pruebas de aceptación con usuarios y el historial de commits revisados.

## 12. Beneficios, limitaciones y riesgos
**Beneficios esperados:** menos errores y retrabajo, un sistema más seguro y confiable con los datos financieros de los usuarios, mejor comunicación dentro del equipo, evidencia del cumplimiento de los requisitos y un mantenimiento más sencillo.

**Limitaciones:** el PAC requiere tiempo para planificar, revisar y documentar; debe ajustarse al tamaño de un proyecto académico con equipo y cronograma limitados; y tener el documento no garantiza la calidad si las actividades no se ejecutan y se les da seguimiento.

**Riesgos y medidas de mitigación**

| **Riesgo** | **Efecto posible** | **Medida de mitigación** |
|---|---|---|
| Poco tiempo para ejecutar los 81 casos | Entrega con pruebas sin ejecutar | Priorizar casos críticos (autenticación, aislamiento, seguridad y cálculos) y ejecutar por módulo desde el ciclo 1 |
| Cambios de requisitos tardíos | Casos de prueba desactualizados | Actualizar SRS y PAC antes de programar el cambio y repetir las pruebas afectadas |
| Inconsistencias entre documentos (por ejemplo, número de tablas) | Confusión en la implementación y en la evaluación | Revisión documental con la lista 5.1 y corrección del DEF-001 |
| Fallas del entorno local (servicios de Apache o MySQL, versión de PHP) | Pruebas que fallan por el entorno y no por el código | Documentar la configuración de Laragon y verificar servicios antes de cada ciclo |
| Pérdida de información de la base de datos | Pérdida de datos y de evidencias | Exportar la base de datos antes de cada entrega y guardar copias en dos lugares |
| Pocos usuarios disponibles para validar | Pruebas de aceptación y usabilidad incompletas | Convocar a los usuarios con anticipación y definir un mínimo de tres personas |

## 13. Licenciamiento y condiciones de uso del proyecto
El Sistema de Gestión Financiera Personal y Presupuestos se desarrolla de manera gratuita con fines estrictamente académicos y formativos dentro del programa Análisis y Desarrollo de Software (ADSO) del SENA (Ficha 3407799).

Bajo esta etapa académica, el software y su documentación asociada (SRS, PAC y Manual de Usuario) cuentan con uso libre y gratuito sin fines comerciales. Sus términos de licenciamiento están sujetos a modificaciones futuras por parte del equipo de desarrollo en caso de evolucionar hacia nuevas versiones o despliegues comerciales/productivos.

Asimismo, las tecnologías base utilizadas (PHP, MySQL/MariaDB, Apache, HTML5, CSS3 y Laragon) operan bajo sus respectivas licencias libres y gratuitas.

## Conclusiones
El Plan de Aseguramiento de Calidad organiza, para el Sistema de Gestión Financiera Personal y Presupuestos, los estándares, las revisiones, las pruebas, los responsables y el manejo de defectos que permitirán desarrollar un software confiable y acorde con el SRS. Sus 81 casos de prueba, cada uno con un procedimiento y un resultado esperado definidos antes de ejecutarlos, cubren las 23 historias de usuario, los 10 módulos funcionales y los requisitos no funcionales más importantes.

El plan no elimina todos los errores, pero ayuda a prevenirlos, a detectarlos oportunamente y a reducir sus consecuencias. En un sistema que maneja información financiera personal, esto significa comprobar que los movimientos se registren correctamente, que los saldos y las ejecuciones presupuestales se calculen de forma coherente, que cada usuario vea únicamente sus datos y que las contraseñas estén protegidas. Su valor real dependerá de que el equipo ejecute las pruebas, registre los resultados y use los indicadores para mejorar el producto y el proceso hasta la entrega.

## Referencias
Cillero, M. (s. f.). *Aseguramiento de la calidad. Métrica 3.* https://manuel.cillero.es/doc/metodologia/metrica-3/interfaces/aseguramiento-de-lacalidad/

Congreso de la República de Colombia. (2012). *Ley 1581 de 2012, por la cual se dictan disposiciones generales para la protección de datos personales.* Bogotá, Colombia.

International Organization for Standardization. (2023). *ISO/IEC/IEEE 12207:2023 Systems and software engineering—Software life cycle processes.* https://www.iso.org/standard/81702.html

OWASP Foundation. (s. f.). *OWASP Top 10 – Web Application Security Risks.* https://owasp.org/www-project-top-ten/

Rocha Suárez, B. A., Vega Pérez, K. S. y Narváez Gonzales, J. J. (s. f.). *Plan de Aseguramiento de Calidad (PAC) en programación.* CIES SENA Neiva.

The PHP Group. (s. f.). *PHP Manual.* https://www.php.net/manual/es/

Universidad Nacional de la Patagonia San Juan Bosco. (s. f.). *Introducción a la ingeniería de software.* https://unpsjb.github.io/ids3t/introduccion.html