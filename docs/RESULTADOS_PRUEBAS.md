# Resultados de verificación

Fecha de ejecución: 2026-12-02.

| Prueba | Resultado |
|---|---|
| Sintaxis de todos los archivos PHP | Correcta |
| Build de producción Angular | Correcto |
| CSRF, login administrador y consulta de dashboard | Correcto |
| Login y permisos del rol Empleado | Correcto; módulos administrativos bloqueados con 403/guard |
| Pedido, preparación, entrega y venta | Correcto; total calculado en backend |
| Descuento de inventario de pedido | Correcto; una salida por pedido/producto |
| Pago completo y liberación de mesa | Correcto; saldo cero y venta Pagada |
| Compra, compleción y entrada de inventario | Correcto; un movimiento por compra/producto |
| Reservaciones confirmadas superpuestas | Correcto; segunda operación rechazada con 409 |
| Venta duplicada para el mismo pedido | Correcto; rechazada con 409 |
| Reporte de ventas con filtros | Correcto |
| Prueba visual del login y dashboard | Correcta en navegador |
| Restricción visual y de ruta para Empleado | Correcta; `/usuarios` redirigió a dashboard |
| Pruebas de humo contra Apache | Correctas mediante `backend\tests\smoke.ps1` |
| Selectores descriptivos | Correctos: cliente por nombre/correo/teléfono, mesa por número/capacidad/estado, categoría, usuario, producto, proveedor, pedido, venta y categoría de reporte |
| Buscadores relacionales | Correctos en formularios genéricos, pedidos, compras y filtros de reportes |
| Reportes descriptivos | Correctos; las consultas omiten claves foráneas numéricas y usan folios, nombres, clientes, mesas y proveedores |
| Verificación visual de usabilidad | Correcta en reservaciones, pedidos, productos, empleados, inventario, movimientos, compras y reportes |

El build puede emitir advertencias de módulos CommonJS de librerías de exportación PDF/XLSX y SweetAlert2. No impiden la compilación ni el funcionamiento.
