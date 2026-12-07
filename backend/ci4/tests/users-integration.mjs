import assert from 'node:assert/strict';

if (!/^buffet_ci4_test_[0-9a-f]{12}$/.test(process.env.CI4_TEST_DATABASE_ISOLATED ?? '')) {
  throw new Error('Esta prueba modifica usuarios: úsala únicamente con una base aislada buffet_ci4_test_*.');
}
const base = process.env.API_URL;
if (!base) throw new Error('Define API_URL para el servidor conectado a la base aislada.');
const password = process.env.TEST_PASSWORD;
if (!password) throw new Error('Define TEST_PASSWORD para la cuenta administradora de prueba.');

function client() {
  let cookie = '';
  return async (path, method = 'GET', body, token) => {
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
  };
}

async function login(request, usuario, contrasena) {
  const csrf = await request('auth/csrf');
  const result = await request('auth/login', 'POST', { usuario, contrasena }, csrf.body.data.token);
  assert.equal(result.status, 200, result.body.message);
  return (await request('auth/csrf')).body.data.token;
}

const admin = client();
const token = await login(admin, 'admin', password);
const usuario = `ci4_test_${Date.now()}`;
const data = { usuario, contrasena: 'Prueba123!', tipo_usuario: 'Empleado', estado: 'Activo' };
const created = await admin('usuarios', 'POST', data, token);
assert.equal(created.status, 200, created.body.message);
assert.equal(created.body.data.usuario, usuario);
assert.ok(!Object.hasOwn(created.body.data, 'contrasena'));
const id = created.body.data.id_usuario;
assert.equal((await admin('usuarios', 'POST', data, token)).status, 409);

const employee = client();
await login(employee, usuario, data.contrasena);
assert.equal((await employee('usuarios')).status, 403);
const updated = await admin(`usuarios/${id}`, 'PUT', { ...data, contrasena: '', tipo_usuario: 'Administrador' }, token);
assert.equal(updated.status, 200, updated.body.message);
assert.equal(updated.body.data.tipo_usuario, 'Administrador');
assert.equal((await admin(`usuarios/${id}`, 'PATCH', { estado: 'Inactivo' }, token)).status, 200);
const inactive = client();
const csrf = await inactive('auth/csrf');
assert.equal((await inactive('auth/login', 'POST', { usuario, contrasena: data.contrasena }, csrf.body.data.token)).status, 403);
assert.equal((await admin(`usuarios/${id}`, 'PATCH', { estado: 'Activo' }, token)).status, 200);
const reactivated = client();
await login(reactivated, usuario, data.contrasena);
assert.equal((await reactivated('usuarios')).status, 200);
assert.equal((await admin(`usuarios/${id}`, 'PUT', { ...data, contrasena: '' }, token)).status, 200);
assert.equal((await reactivated('usuarios')).status, 403);
assert.equal((await admin(`usuarios/${id}`, 'PATCH', { estado: 'Inactivo' }, token)).status, 200);
assert.equal((await reactivated('auth/me')).status, 401);
console.log('CI4: alta, duplicado, edición, roles y cambios de estado de usuarios verificados.');
