# Matriz de cumplimiento

Esta matriz identifica implementación y casos representativos; no acredita pruebas exhaustivas de cada formulario, regla o condición concurrente. El backend activo es `backend\ci4`, con Angular como frontend.

## Requerimientos funcionales

| ID | Requisito | Implementación | Prueba |
|---|---|---|---|
| RF-01 | Inicio, sesión, roles y salida | `Api\Auth`, filtros y guardas Angular | Prueba HTTP de login y `/dashboard` |
| RF-02 | Usuarios | `Api\Users` y página `usuarios` | Creación, edición, activación e inactivación |
| RF-03 | Empleados | `Api\Catalog`, página `empleados`, FK única | Alta y actualización por administrador |
| RF-04 | Clientes | `Api\Catalog`, página `clientes` | Alta, estado activo/inactivo y rechazo en nuevas operaciones |
| RF-05 | Mesas | `Api\Catalog` y tarjetas visuales | Estados y capacidad desde API |
| RF-06 | Categorías | `Api\Catalog` y página `categorias` | Unicidad y estados validados por API |
| RF-07 | Productos | `Api\Catalog` y página `productos` | Precio, categoría y disponibilidad |
| RF-08 | Reservaciones | `Api\Reservations` | Capacidad, solape y transición de estado |
| RF-09 | Pedidos | `Api\Orders` | Transacción de encabezado/detalles |
| RF-10 | Ventas | `Api\Sales` | Venta única al entregar |
| RF-11 | Pagos | `Api\Payments` | Pagos parciales, saldo, cancelación y método |
| RF-12 | Inventario | `Api\Inventory` | Entrada/salida y stock negativo |
| RF-13 | Proveedores | `Api\Catalog` | Acceso administrativo y estado |
| RF-14 | Compras | `Api\Purchases` | Compra y entrada única al completar |
| RF-15 | Reportes | `Api\Reports` y página de reportes | Filtros, totales y generación de blobs PDF/Excel; descarga no confirmada |
| RF-16 | Notificaciones | SweetAlert2 en Angular | Resultado exitoso o error del servidor |

## Reglas de negocio

| ID | Regla | Evidencia |
|---|---|---|
| RN-01 | Usuario único | `tbl_usuarios.usuario UNIQUE` y `Api\Users` |
| RN-02 | Permisos por rol | Guardas, menú y filtro `ApiAuth` |
| RN-03 | Cuenta válida por empleado | FK y columna única en `tbl_empleados` |
| RN-04 | Mesa y capacidad | `Api\Catalog` y restricción única |
| RN-05 | Capacidad en reservación | `Api\Reservations` |
| RN-06 | Sin solape confirmado | comparación de intervalos de 120 minutos |
| RN-07 | Campos obligatorios | Validación de `Api\Reservations` |
| RN-08 | Producto válido y precio positivo | FK, disponibilidad y validación decimal |
| RN-09 | Producto no disponible bloqueado | `Api\Orders::create` |
| RN-10 | Pedido con detalle | validación de arreglo no vacío |
| RN-11 | Cantidades positivas | Reglas de validación CI4 con mínimo 1 |
| RN-12 | Subtotal correcto | cálculo backend con precio MySQL |
| RN-13 | Total por suma de detalles | ventas/reportes calculados desde detalles |
| RN-14 | Venta de pedido registrado | FK y transición Entregado |
| RN-15 | Venta pagada al cubrir total | `Api\Payments::create` |
| RN-16 | Pago positivo sin exceder saldo | bloqueo FOR UPDATE y comparación |
| RN-17 | Inventario no negativo | transacciones con bloqueo de fila |
| RN-18 | Alertas de inventario | consultas de dashboard/reportes |
| RN-19 | Movimiento completo | motivo, fecha, tipo, producto y cantidad |
| RN-20 | Compra con proveedor | validación de proveedor activo |
| RN-21 | Total de compra | suma backend de subtotales |
| RN-22 | Historial protegido | no se ofrecen borrados físicos |
| RN-23 | Confirmaciones y errores | SweetAlert2 y respuestas JSON |
| RN-24 | Contraseñas con hash | `password_hash` y `password_verify` |

## Pruebas mínimas de aceptación

1. Administrador puede entrar, consultar todos los recursos y administrar usuarios.
2. Empleado recibe HTTP 403 al intentar administrar usuarios, productos, proveedores, compras o movimientos.
3. Reservaciones superpuestas de una mesa confirmada reciben HTTP 409.
4. Un pedido usa precios actuales de MySQL y guarda el precio histórico.
5. Pasar a preparación descuenta inventario una sola vez.
6. Entregar genera exactamente una venta.
7. Los pagos no pueden superar el saldo y actualizan la venta.
8. Completar una compra ingresa inventario una sola vez.
9. El build Angular termina sin errores.
10. Los reportes respetan fechas, estado, categoría o método según corresponda.
