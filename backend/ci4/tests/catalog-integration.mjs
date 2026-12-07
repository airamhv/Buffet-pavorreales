import assert from 'node:assert/strict';

if (!/^buffet_ci4_test_[0-9a-f]{12}$/.test(process.env.CI4_TEST_DATABASE_ISOLATED ?? '')) {
  throw new Error('Esta prueba modifica registros: úsala únicamente con una base aislada buffet_ci4_test_*.');
}
const base = process.env.API_URL;
const password = process.env.TEST_PASSWORD;
if (!base || !password) throw new Error('Define API_URL y TEST_PASSWORD para la prueba aislada.');

async function login(username) {
  let cookie = '';
  async function request(path, method = 'GET', body, token) {
    const headers = { Accept: 'application/json' };
    if (cookie) headers.Cookie = cookie;
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    if (token) headers['X-CSRF-Token'] = token;
    const response = await fetch(`${base}/${path}`, {
      method, headers, body: body === undefined ? undefined : JSON.stringify(body),
    });
    const setCookie = response.headers.getSetCookie().at(-1);
    if (setCookie) cookie = setCookie.split(';')[0];
    return { status: response.status, body: await response.json() };
  }
  const csrf = await request('auth/csrf');
  const result = await request('auth/login', 'POST', { usuario: username, contrasena: password }, csrf.body.data.token);
  assert.equal(result.status, 200);
  return { request, token: (await request('auth/csrf')).body.data.token };
}
const admin = await login('admin');
const employee = await login('empleado');
async function create(resource, data, actor = admin) {
  const result = await actor.request(resource, 'POST', data, actor.token);
  assert.equal(result.status, 200, `${resource}: ${JSON.stringify(result.body)}`);
  return result.body.data;
}

const categoryData = { nombre_categoria: 'Categoría prueba', descripcion: 'Prueba', estado: 'Activo' };
assert.equal((await employee.request('categorias', 'POST', categoryData, employee.token)).status, 403);
const category = await create('categorias', categoryData);
assert.equal((await admin.request('categorias', 'POST', categoryData, admin.token)).status, 409);
const product = await create('productos', { nombre_producto: 'Producto prueba', descripcion: '', precio: '12.50', disponibilidad: 'Disponible', id_categoria: category.id_categoria });
const productList = await employee.request('productos');
assert.equal(productList.status, 200);
assert.equal(productList.body.data[0].nombre_categoria, category.nombre_categoria);
assert.equal(typeof productList.body.data[0].id_producto, 'number');
assert.equal(Number(productList.body.data[0].cantidad_actual), 0);
assert.equal((await admin.request('productos', 'POST', { nombre_producto: 'Inválido', precio: '-1', disponibilidad: 'Disponible', id_categoria: category.id_categoria }, admin.token)).status, 422);
const movement = { id_producto: product.id_producto, tipo_movimiento: 'Entrada', cantidad: 10, motivo: 'Entrada de prueba' };
assert.equal((await employee.request('movimientos-inventario', 'POST', movement, employee.token)).status, 403);
assert.equal((await admin.request('movimientos-inventario', 'POST', movement, admin.token)).status, 201);
assert.equal((await admin.request('inventario', 'POST', { ...movement, tipo_movimiento: 'Salida', cantidad: 11 }, admin.token)).status, 409);
assert.equal((await admin.request('inventario', 'POST', { ...movement, tipo_movimiento: 'Salida', cantidad: 4 }, admin.token)).status, 201);
assert.equal((await admin.request('inventario', 'POST', { ...movement, cantidad: -1 }, admin.token)).status, 422);
assert.equal((await admin.request('inventario', 'PUT', { id_producto: product.id_producto, stock_minimo: 8 }, admin.token)).status, 200);
const inventory = await employee.request('inventario');
assert.equal(Number(inventory.body.data[0].cantidad_actual), 6);
assert.equal(Number(inventory.body.data[0].stock_minimo), 8);
assert.equal(inventory.body.data[0].nivel, 'Stock bajo');
assert.equal((await employee.request('movimientos-inventario')).status, 403);
assert.equal((await admin.request('movimientos-inventario')).body.data.length, 2);

const tableData = { numero_mesa: 1001, capacidad: 4, estado: 'Disponible' };
const table = await create('mesas', tableData, employee);
assert.equal((await employee.request('mesas', 'POST', tableData, employee.token)).status, 409);
assert.equal((await employee.request(`mesas/${table.id_mesa}`, 'PUT', { ...tableData, capacidad: 6 }, employee.token)).status, 200);

const clientData = { nombre: 'Cliente', apellido_paterno: 'Prueba', telefono: '5551234567', correo: 'cliente-prueba@example.test' };
const client = await create('clientes', clientData, employee);
assert.equal(client.estado, 'Activo');
assert.equal((await employee.request('clientes', 'POST', clientData, employee.token)).status, 409);
assert.equal((await employee.request(`clientes/${client.id_cliente}`, 'PATCH', { estado: 'Inactivo' }, employee.token)).status, 200);
assert.equal((await employee.request('clientes')).body.data[0].estado, 'Inactivo');
assert.equal((await employee.request(`clientes/${client.id_cliente}`, 'PATCH', { estado: 'Activo' }, employee.token)).status, 200);
assert.equal((await employee.request('clientes', 'POST', { ...clientData, correo: 'no-es-correo' }, employee.token)).status, 422);
const reservationData = { id_cliente: client.id_cliente, id_mesa: table.id_mesa, fecha: '2099-12-31', hora: '23:30', cantidad_personas: 4, estado: 'Confirmada' };
assert.equal((await employee.request('reservaciones', 'POST', { ...reservationData, cantidad_personas: 7 }, employee.token)).status, 422);
const reservation = await create('reservaciones', reservationData, employee);
assert.equal((await employee.request('reservaciones', 'POST', { ...reservationData, fecha: '2100-01-01', hora: '00:30' }, employee.token)).status, 409);
const later = await create('reservaciones', { ...reservationData, fecha: '2100-01-01', hora: '02:00' }, employee);
assert.equal((await employee.request(`reservaciones/${reservation.id_reservacion}/cancelar`, 'PATCH', { accion: 'cancelar' }, employee.token)).status, 200);
assert.equal((await employee.request('mesas')).body.data[0].estado, 'Reservada');
assert.equal((await employee.request(`reservaciones/${later.id_reservacion}/finalizar`, 'PATCH', { accion: 'finalizar' }, employee.token)).status, 200);
assert.equal((await employee.request('mesas')).body.data[0].estado, 'Disponible');
assert.equal((await employee.request(`clientes/${client.id_cliente}`, 'PATCH', { estado: 'Inactivo' }, employee.token)).status, 200);
assert.equal((await employee.request('reservaciones', 'POST', reservationData, employee.token)).status, 409);
assert.equal((await employee.request('reservaciones')).body.data.length, 2);
const orderData = { id_mesa: table.id_mesa, id_cliente: client.id_cliente, detalles: [{ id_producto: product.id_producto, cantidad: 2 }] };
assert.equal((await employee.request('pedidos', 'POST', orderData, employee.token)).status, 422);
assert.equal((await employee.request(`clientes/${client.id_cliente}`, 'PATCH', { estado: 'Activo' }, employee.token)).status, 200);
const order = await create('pedidos', orderData, employee);
assert.equal(order.total, 25);
assert.equal((await employee.request('pedidos', 'POST', orderData, employee.token)).status, 409);
assert.equal((await employee.request(`pedidos/${order.id_pedido}/preparar`, 'PATCH', { accion: 'preparar' }, employee.token)).status, 200);
assert.equal((await employee.request(`pedidos/${order.id_pedido}/preparar`, 'PATCH', { accion: 'preparar' }, employee.token)).status, 409);
assert.equal(Number((await employee.request('inventario')).body.data[0].cantidad_actual), 4);
assert.equal((await employee.request(`pedidos/${order.id_pedido}/listo`, 'PATCH', { accion: 'listo' }, employee.token)).status, 200);
assert.equal((await employee.request(`pedidos/${order.id_pedido}/entregar`, 'PATCH', { accion: 'entregar' }, employee.token)).status, 200);
const saleId = (await employee.request('pedidos')).body.data[0].id_venta;
assert.ok(saleId);
assert.equal((await employee.request('ventas', 'POST', { id_pedido: order.id_pedido }, employee.token)).status, 409);
const paymentData = { id_venta: saleId, monto: 10, metodo_pago: 'Efectivo', monto_recibido: 20 };
const firstPayment = await employee.request('pagos', 'POST', paymentData, employee.token);
assert.equal(firstPayment.status, 201, JSON.stringify(firstPayment.body));
assert.equal(firstPayment.body.data.saldo, 15);
assert.equal(firstPayment.body.data.cambio, 10);
assert.equal((await employee.request('pagos', 'POST', { ...paymentData, monto: 16, monto_recibido: 16 }, employee.token)).status, 409);
assert.equal((await employee.request(`pagos/${firstPayment.body.data.id_pago}/cancelar`, 'PATCH', { accion: 'cancelar' }, employee.token)).status, 403);
assert.equal((await admin.request(`pagos/${firstPayment.body.data.id_pago}/cambiar_metodo`, 'PATCH', { accion: 'cambiar_metodo', metodo_pago: 'Tarjeta' }, admin.token)).status, 200);
assert.equal((await admin.request(`pagos/${firstPayment.body.data.id_pago}/cancelar`, 'PATCH', { accion: 'cancelar' }, admin.token)).status, 200);
assert.equal((await admin.request(`pagos/${firstPayment.body.data.id_pago}/cancelar`, 'PATCH', { accion: 'cancelar' }, admin.token)).status, 409);
const fullPayment = await employee.request('pagos', 'POST', { id_venta: saleId, monto: 25, metodo_pago: 'Tarjeta' }, employee.token);
assert.equal(fullPayment.status, 201, JSON.stringify(fullPayment.body));
assert.equal(fullPayment.body.data.saldo, 0);
assert.equal((await employee.request('ventas')).body.data[0].estado, 'Pagada');
assert.equal((await employee.request('mesas')).body.data[0].estado, 'Disponible');

const employeeData = { nombre: 'Empleado', apellido_paterno: 'Prueba', puesto: 'Mesero', fecha_contratacion: '2026-01-01', estado: 'Activo' };
const worker = await create('empleados', employeeData);
assert.equal((await admin.request(`empleados/${worker.id_empleado}`, 'PUT', { ...employeeData, puesto: 'Cajero' }, admin.token)).status, 200);
assert.equal((await admin.request('empleados', 'POST', { ...employeeData, fecha_contratacion: '2026-02-30' }, admin.token)).status, 422);

const supplier = await create('proveedores', { nombre_proveedor: 'Proveedor prueba', telefono: '5550000000', estado: 'Activo' });
assert.equal((await employee.request('proveedores')).status, 403);
const purchaseData = { id_proveedor: supplier.id_proveedor, fecha: '2026-01-01', detalles: [{ id_producto: product.id_producto, cantidad: 3, costo_unitario: 5 }] };
assert.equal((await employee.request('compras', 'POST', purchaseData, employee.token)).status, 403);
assert.equal((await admin.request('compras', 'POST', { ...purchaseData, detalles: [{ ...purchaseData.detalles[0], cantidad: -1 }] }, admin.token)).status, 422);
const purchase = await create('compras', purchaseData);
assert.equal(Number(purchase.total), 15);
assert.equal((await admin.request(`compras/${purchase.id_compra}/completar`, 'PATCH', { accion: 'completar' }, admin.token)).status, 200);
assert.equal((await admin.request(`compras/${purchase.id_compra}/completar`, 'PATCH', { accion: 'completar' }, admin.token)).status, 409);
assert.equal(Number((await admin.request('inventario')).body.data[0].cantidad_actual), 7);
assert.equal((await admin.request(`proveedores/${supplier.id_proveedor}`, 'PATCH', { estado: 'Inactivo' }, admin.token)).status, 200);
assert.equal((await admin.request('compras', 'POST', purchaseData, admin.token)).status, 422);
console.log('CI4: catálogos y flujos de inventario, reservaciones, pedidos, ventas, pagos y compras verificados en una base aislada.');
