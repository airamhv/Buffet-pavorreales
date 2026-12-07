# Buffet Los Pavorreales

Sistema de gestión de restaurante con Angular y TypeScript en el frontend y una API REST MVC con CodeIgniter 4 y PHP en el backend. Usa MySQL/MariaDB, Bootstrap, Bootstrap Icons, SweetAlert2, Chart.js, SheetJS y jsPDF.

## Estructura

- `frontend\`: aplicación Angular.
- `backend\ci4\`: aplicación CodeIgniter 4, sus rutas, controladores, modelos, filtros y migración.
- `backend\controllers\`, `backend\public\` y demás archivos del backend original: respaldo; Angular no los usa.
- `database\`: esquema original y migración SQL incremental.
- `docs\`: documentación y matriz de cumplimiento.

## Requisitos

Windows con XAMPP, PHP 8.2 o posterior con `intl`, `mysqli` y `mbstring`, Composer, Node.js 20 o posterior y npm. MySQL/MariaDB debe estar disponible en `127.0.0.1:3307`. La migración SQL incremental se comprobó con MariaDB de XAMPP; usa sintaxis `IF NOT EXISTS` que puede requerir adaptación en otras versiones de MySQL.

## Base de datos e instalación

1. Inicie MySQL desde XAMPP y haga un respaldo antes de cualquier modificación. La base actual ya existe: **no importe el esquema original sobre ella**.
2. Solo para una instalación nueva, importe `database\buffet_los_pavorreales_original.sql`. Este archivo crea la base y las 16 tablas; no lo ejecute si ya existen.
3. Si no se ha aplicado, ejecute una sola vez `database\migraciones\001_integridad_operativa.sql`. Agrega referencias de pedido y compra, claves únicas e índices. No lo repita: algunas restricciones no son idempotentes. Compruebe antes las columnas y restricciones existentes; respalde y resuelva conflictos antes de aplicarlo.
4. Copie `backend\ci4\.env.example` a `backend\ci4\.env` si todavía no existe y ajuste las variables `database.default.*` a su instalación. El ejemplo usa `root`, contraseña vacía y puerto `3307`; no son valores apropiados para producción.
5. Instale las dependencias de CI4 con Composer desde `backend\ci4` si faltan. Active `intl` en el PHP que utiliza Composer.
6. Desde `backend\ci4`, ejecute `php -d extension=intl spark migrate`. La migración de CI4 agrega `tbl_clientes.estado` sin eliminar clientes; CI4 también crea su tabla de seguimiento. Si ya está aplicada, no vuelva a ejecutarla manualmente. Omita `-d extension=intl` si `intl` ya está habilitada.
7. Si necesita un catálogo ficticio para una base local vacía, seleccione esa base e importe `backend\ci4\deploy\demo.sql` una sola vez. Configure las cuentas locales por separado.
8. Instale las dependencias del frontend con `npm.cmd install` desde `frontend`.

## Inicio en CMD

Con MySQL iniciado, abra dos terminales:

**Backend:**

```cmd
cd /d C:\xampp\htdocs\Programacion_web_avamzada\buffet-los-pavorreales\backend\ci4
php -d extension=intl -S 127.0.0.1:8081 -t public public\index.php
```

**Frontend:**

```cmd
cd /d C:\xampp\htdocs\Programacion_web_avamzada\buffet-los-pavorreales\frontend
npm.cmd start -- --host 127.0.0.1
```

Abra `http://127.0.0.1:4200`. El proxy de desarrollo envía `/api` a `http://127.0.0.1:8081` sin utilizar Apache ni el backend original. Use siempre el mismo host para la sesión. El servidor integrado de PHP y el proxy de Angular son para desarrollo, no para producción.

## Acceso local

Usa las cuentas configuradas en tu base de desarrollo. Las contraseñas se almacenan mediante hash y se entregan por un canal privado.

## API y seguridad

El punto de entrada es `backend\ci4\public\index.php`. Las respuestas JSON siguen `{success, message, data, errors}`. La autenticación utiliza sesiones; `GET /api/auth/csrf` entrega el token de sesión que se envía en `X-CSRF-Token` para operaciones mutables. Los filtros de CI4 verifican sesión y rol; las rutas administrativas no están disponibles para empleados.

La aplicación registra pedidos con detalles, genera ventas al entregar y controla los pagos y movimientos de inventario mediante transacciones. La preparación de pedidos y recepción de compras rechazan transiciones repetidas; las restricciones únicas de la migración incremental protegen los movimientos asociados.

Una mesa marcada como `Reservada` no acepta pedidos: debe finalizarse o cancelarse la reservación antes de tomar el pedido. La marca `Reservada` se mantiene mientras exista alguna reservación confirmada, incluso futura; el flujo de atención por horario aún requiere revisión. La cancelación de un pago recalcula la venta, pero no vuelve a ocupar la mesa liberada.

## Pruebas realizadas y limitaciones

- Compilación Angular: `npm.cmd run build`, exitosa con advertencias existentes de módulos CommonJS.
- Sintaxis de 80 archivos PHP de `backend\ci4\app`: sin errores.
- Autenticación, CSRF, permisos de ambos roles, dashboard y filtros/totales de reportes: pruebas HTTP, también a través del proxy Angular.
- En una base temporal aislada con el esquema y claves foráneas se verificaron casos representativos de catálogos, clientes activos/inactivos, inventario, reservaciones, pedidos, ventas, pagos y compras, incluidos rechazos por stock o saldo y acciones repetidas. La base temporal se eliminó después.
- Navegación en navegador, restricción de usuarios para empleado, visibilidad de SweetAlert2 sobre formularios, gráfica de reporte y generación de blobs PDF/Excel con datos: comprobadas. La descarga efectiva de archivos no se confirmó en el navegador de pruebas.

No se han verificado exhaustivamente todos los formularios, las 24 reglas en todos sus casos ni las operaciones concurrentes. Los scripts `backend\ci4\tests\catalog-integration.mjs` y `users-integration.mjs` **modifican datos**: ejecútelos únicamente contra una base aislada; el primero requiere `CI4_TEST_DATABASE_ISOLATED`, `API_URL` y `TEST_PASSWORD`. `auth-integration.mjs` prueba sesiones y consultas; por ejemplo, con ambos servidores activos y las contraseñas de prueba ya cargadas en las variables del proceso:

```cmd
cd /d C:\xampp\htdocs\Programacion_web_avamzada\buffet-los-pavorreales
set API_URL=http://127.0.0.1:4200/api
node backend\ci4\tests\auth-integration.mjs
set TEST_PASSWORD=
```

La matriz en `docs\MATRIZ_CUMPLIMIENTO.md` es una guía de trazabilidad y no demuestra por sí sola cobertura exhaustiva.

## Despliegue en Railway

El sistema está disponible en [Buffet Los Pavorreales](https://frontend-production-0d5ce4e7.up.railway.app). Los servicios de aplicación despliegan automáticamente desde `main` de [GitHub](https://github.com/airamhv/Buffet-pavorreales).

El proyecto usa tres servicios en el mismo entorno de Railway. Confirma el plan, los créditos y el límite de uso de la cuenta antes de activarlos.

| Servicio | Origen y directorio | Exposición |
|---|---|---|
| `Frontend` | Repositorio GitHub, `/frontend`, Dockerfile de Angular y Caddy | Dominio HTTPS público |
| `Backend` | Mismo repositorio y rama, `/backend/ci4`, Dockerfile de PHP y Apache | Red privada |
| `MySQL` | Plantilla MySQL de Railway con volumen persistente | Red privada |

Conecta los dos contenedores a la rama verificada de GitHub y deja habilitado el despliegue automático. Configura estas variables en Railway. Ajusta los nombres de servicio en las referencias si los cambias.

| Servicio | Variable | Valor |
|---|---|---|
| Backend | `PORT` | `8080` |
| Backend | `PUBLIC_BASE_URL` | `https://<dominio-público-del-frontend>/` |
| Backend | `MYSQLHOST` | `${{MySQL.MYSQLHOST}}` |
| Backend | `MYSQLPORT` | `${{MySQL.MYSQLPORT}}` |
| Backend | `MYSQLUSER` | `${{MySQL.MYSQLUSER}}` |
| Backend | `MYSQLPASSWORD` | `${{MySQL.MYSQLPASSWORD}}` |
| Backend | `MYSQLDATABASE` | `${{MySQL.MYSQLDATABASE}}` |
| Backend | `DEPLOY_DEMO_DATA` | `1` para un catálogo ficticio al inicializar una base vacía |
| Frontend | `PORT` | `8080` |
| Frontend | `BACKEND_UPSTREAM` | `backend.railway.internal:8080` en el proyecto actual. Para otra instalación, usa el DNS privado que Railway asigna al backend. |

En **Backend → Settings → Deploy** configura `php spark deploy:database` como comando previo al despliegue. El comando importa el esquema compatible con MySQL en una base vacía y registra las migraciones de CodeIgniter. En los siguientes despliegues conserva las tablas y ejecuta las migraciones pendientes. Si la inicialización se interrumpe y deja un esquema incompleto, revisa la base antes de reintentar. Usa el respaldo privado para recuperación local y conserva los datos personales fuera del repositorio y del entorno de demostración.

Caddy resuelve las rutas de Angular al recargar y reenvía `/api` al backend por la red privada. La sesión viaja por el mismo dominio, con cookie HTTPS. La aplicación usa archivos de sesión temporales y una réplica del backend. Un nuevo contenedor puede requerir iniciar sesión de nuevo. Los registros de negocio persisten en el volumen de MySQL.

### Acceso inicial

Desde la terminal privada del backend en Railway, crea una sola cuenta administradora. Usa una contraseña aleatoria de 16 a 72 bytes y consérvala en un gestor de contraseñas. En una terminal interactiva Bash:

```bash
read -rs -p 'Contraseña de administrador: ' buffet_password
printf '\n'
printf '%s\n' "$buffet_password" | php spark deploy:admin nombre-administrador
unset buffet_password
```

Inicia sesión por HTTPS y crea desde **Usuarios** una cuenta de tipo **Empleado** con otra contraseña aleatoria. Entrega ambos accesos por un canal privado. El catálogo de demostración no crea cuentas.

En el despliegue actual las dos cuentas ya están creadas. Recupera sus contraseñas mediante el archivo cifrado entregado al responsable del entorno. En una base nueva, vuelve a ejecutar el procedimiento de acceso inicial.

### Pruebas y actualizaciones

- Comprueba la página de inicio de sesión, la recarga de rutas, `GET /api/auth/csrf` y `GET /api/auth/me` sin sesión, que debe responder 401.
- Ejecuta `node backend/ci4/tests/auth-integration.mjs` con `API_URL` apuntando al dominio HTTPS más `/api`, y con `TEST_ADMIN_USER`, `TEST_EMPLOYEE_USER`, `TEST_ADMIN_PASSWORD` y `TEST_EMPLOYEE_PASSWORD` cargadas de forma privada. El script verifica sesiones, roles, CSRF, dashboard y reportes.
- Usa registros ficticios para verificar alta, edición y estados de clientes, reservaciones, pedidos, ventas, cobros, inventario, compras, exportaciones y persistencia tras un redespliegue.
- Los cambios subidos a la rama conectada disparan el despliegue. Respalda MySQL antes de cambios de esquema, agrega nuevas migraciones de CodeIgniter y revisa los logs y la prueba HTTPS tras cada publicación.

## Problemas frecuentes

- **Failed to fetch:** confirme que ambos servidores y MySQL están activos, que el puerto de MySQL es `3307` y que el proxy apunta al puerto `8081`.
- **Error de `intl`:** habilite la extensión en el PHP usado o utilice el comando con `-d extension=intl`.
- **401/403:** revise la sesión, el rol y el token CSRF. Las cookies y el token deben pertenecer a la misma sesión.
- En producción configure HTTPS, cookies seguras, servidor web, permisos mínimos de MySQL, copias de seguridad y credenciales propias. No publique `.env`, respaldos ni archivos SQL.
