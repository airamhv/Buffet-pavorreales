import assert from 'node:assert/strict';

const base = process.env.API_URL ?? 'http://127.0.0.1:8081/api';
const adminPassword = process.env.TEST_ADMIN_PASSWORD ?? process.env.TEST_PASSWORD;
const employeePassword = process.env.TEST_EMPLOYEE_PASSWORD ?? process.env.TEST_PASSWORD;
if (!adminPassword || !employeePassword) {
  throw new Error('Define TEST_ADMIN_PASSWORD y TEST_EMPLOYEE_PASSWORD para las cuentas de prueba.');
}

async function sessionFor(username, role, password) {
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
  assert.equal((await request('auth/me')).status, 401);
  assert.equal((await request('dashboard')).status, 401);
  assert.equal((await request('reportes/ventas')).status, 401);
  assert.equal((await request('usuarios')).status, 401);
  const missingCsrf = await request('auth/login', 'POST', { usuario: username, contrasena: password });
  assert.equal(missingCsrf.status, 403);
  assert.equal(missingCsrf.body.success, false);
  assert.match(missingCsrf.body.message, /token de seguridad/i);
  const csrf = await request('auth/csrf');
  assert.equal(csrf.status, 200);
  const badLogin = await request('auth/login', 'POST', { usuario: username, contrasena: 'incorrecta' }, csrf.body.data.token);
  assert.equal(badLogin.status, 401);
  assert.equal(badLogin.body.success, false);
  const invalid = await request('auth/login', 'POST', { usuario: '', contrasena: '' }, csrf.body.data.token);
  assert.equal(invalid.status, 422);
  const login = await request('auth/login', 'POST', { usuario: username, contrasena: password }, csrf.body.data.token);
  assert.equal(login.status, 200, login.body.message);
  assert.equal(login.body.data.tipo_usuario, role);
  const me = await request('auth/me');
  assert.equal(me.status, 200);
  assert.equal(me.body.data.usuario, username);
  const dashboard = await request('dashboard');
  assert.equal(dashboard.status, 200, dashboard.body.message);
  assert.equal(dashboard.body.data.admin, role === 'Administrador');
  assert.equal(typeof dashboard.body.data.cards.ventas_dia, 'number');
  for (const key of ['salesDaily', 'salesMonthly', 'topProducts', 'paymentMethods', 'recentOrders', 'upcoming', 'alerts']) {
    assert.ok(Array.isArray(dashboard.body.data[key]), `Falta la serie ${key}`);
  }
  for (const type of ['ventas', 'pedidos', 'productos', 'clientes', 'inventario', 'pagos', 'reservaciones', 'compras', 'movimientos']) {
    const report = await request(`reportes/${type}?desde=2000-01-01&hasta=2099-12-31`);
    if (role !== 'Administrador' && ['compras', 'movimientos'].includes(type)) {
      assert.equal(report.status, 403);
      continue;
    }
    assert.equal(report.status, 200, `${type}: ${report.body.message}`);
    assert.ok(Array.isArray(report.body.data.filas));
    const sum = report.body.data.filas.reduce((total, row) => total + Number(row[{
      ventas: 'total', pedidos: 'total', productos: 'importe', clientes: 'total',
      inventario: 'cantidad_actual', pagos: 'monto', reservaciones: 'cantidad_personas',
      compras: 'total', movimientos: 'cantidad',
    }[type]] || 0), 0);
    assert.ok(Math.abs(report.body.data.total - sum) < 0.011);
  }
  for (const [type, status] of [['ventas', 'Cancelada'], ['pedidos', 'Cancelado'], ['pagos', 'Completado'], ['reservaciones', 'Confirmada']]) {
    const all = await request(`reportes/${type}?desde=2000-01-01&hasta=2099-12-31`);
    const filtered = await request(`reportes/${type}?desde=2000-01-01&hasta=2099-12-31&estado=${status}`);
    assert.deepEqual(filtered.body.data.filas, all.body.data.filas.filter(row => row.estado === status));
  }
  const allPayments = await request('reportes/pagos?desde=2000-01-01&hasta=2099-12-31');
  const cashPayments = await request('reportes/pagos?desde=2000-01-01&hasta=2099-12-31&metodo_pago=Efectivo');
  assert.deepEqual(cashPayments.body.data.filas, allPayments.body.data.filas.filter(row => row.metodo_pago === 'Efectivo'));
  assert.equal((await request('reportes/ventas?desde=2026-02-30')).status, 422);
  assert.equal((await request('reportes/ventas?desde=2026-02-01&hasta=2026-01-01')).status, 422);
  assert.equal((await request('reportes/productos?categoria=-1')).status, 422);
  assert.equal((await request('reportes/desconocido')).status, 404);
  const tokenAfterLogin = await request('auth/csrf');
  const users = await request('usuarios');
  if (role === 'Administrador') {
    assert.equal(users.status, 200);
    assert.ok(users.body.data.every(user => !Object.hasOwn(user, 'contrasena')));
    const invalidUser = await request('usuarios', 'POST', { usuario: '', tipo_usuario: 'Empleado', estado: 'Activo', contrasena: '123' }, tokenAfterLogin.body.data.token);
    assert.equal(invalidUser.status, 422);
    const selfDisable = await request(`usuarios/${me.body.data.id_usuario}`, 'PATCH', { estado: 'Inactivo' }, tokenAfterLogin.body.data.token);
    assert.equal(selfDisable.status, 409);
  } else {
    assert.equal(users.status, 403);
    assert.equal((await request('usuarios', 'POST', { usuario: 'denegado' }, tokenAfterLogin.body.data.token)).status, 403);
  }
  assert.equal((await request('auth/logout', 'POST', {}, tokenAfterLogin.body.data.token)).status, 200);
  assert.equal((await request('auth/me')).status, 401);
}

await sessionFor(process.env.TEST_ADMIN_USER ?? 'admin', 'Administrador', adminPassword);
await sessionFor(process.env.TEST_EMPLOYEE_USER ?? 'empleado', 'Empleado', employeePassword);
console.log('CI4: autenticación, permisos, dashboard y reportes verificados.');
