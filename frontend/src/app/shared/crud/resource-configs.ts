import { CrudConfig } from './crud-config';

const activo = [{ value: 'Activo', label: 'Activo' }, { value: 'Inactivo', label: 'Inactivo' }];
const adminOnly = ['Administrador'];
const text = (row: Record<string, unknown>, ...keys: string[]) =>
  keys.map(key => String(row[key] || '').trim()).filter(Boolean).join(' ');
const money = (value: unknown) => Number(value || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
const clientLabel = (row: Record<string, unknown>) =>
  `${text(row, 'nombre', 'apellido_paterno', 'apellido_materno')} · ${text(row, 'correo') || text(row, 'telefono') || 'Sin contacto'}`;

export const resourceConfigs: Record<string, CrudConfig> = {
  usuarios: {
    resource: 'usuarios', title: 'Usuarios', subtitle: 'Accesos y niveles de autorización.', icon: 'bi-person-lock', idField: 'id_usuario', writeRoles: adminOnly,
    fields: [
      { name: 'usuario', label: 'Usuario', required: true, placeholder: 'Ej. jperez' },
      { name: 'contrasena', label: 'Contraseña', type: 'password', required: true, createOnly: true, showInTable: false },
      { name: 'tipo_usuario', label: 'Tipo de usuario', type: 'select', required: true, options: [{ value: 'Administrador', label: 'Administrador' }, { value: 'Empleado', label: 'Empleado' }], format: 'badge' },
      { name: 'estado', label: 'Estado', type: 'select', required: true, options: activo, format: 'badge' },
    ],
  },
  empleados: {
    resource: 'empleados', title: 'Empleados', subtitle: 'Administración del equipo de trabajo.', icon: 'bi-person-badge', idField: 'id_empleado', writeRoles: adminOnly,
    fields: [
      { name: 'nombre', label: 'Nombre(s)', required: true },
      { name: 'apellido_paterno', label: 'Apellido paterno', required: true },
      { name: 'apellido_materno', label: 'Apellido materno' },
      { name: 'telefono', label: 'Teléfono' },
      { name: 'puesto', label: 'Puesto', required: true },
      { name: 'fecha_contratacion', label: 'Fecha de contratación', type: 'date', required: true, format: 'date' },
      { name: 'id_usuario', label: 'Cuenta de acceso', type: 'select', showInTable: false, lookup: {
        resource: 'usuarios', valueKey: 'id_usuario',
        label: row => `${row['usuario']} · ${row['tipo_usuario']}${row['id_empleado'] ? ` · asignada a ${row['empleado']}` : ''}`,
      } },
      { name: 'usuario', label: 'Cuenta relacionada', editable: false, form: false },
      { name: 'estado', label: 'Estado', type: 'select', required: true, options: activo, format: 'badge' },
    ],
  },
  clientes: {
    resource: 'clientes', title: 'Clientes', subtitle: 'Directorio de atención personalizada.', icon: 'bi-people', idField: 'id_cliente', canDelete: false,
    fields: [
      { name: 'nombre', label: 'Nombre(s)', required: true },
      { name: 'apellido_paterno', label: 'Apellido paterno', required: true },
      { name: 'apellido_materno', label: 'Apellido materno' },
      { name: 'telefono', label: 'Teléfono', required: true },
      { name: 'correo', label: 'Correo', type: 'email' },
      { name: 'estado', label: 'Estado', editable: false, form: false, format: 'badge' },
    ],
  },
  mesas: {
    resource: 'mesas', title: 'Mesas', subtitle: 'Capacidad y disponibilidad del salón.', icon: 'bi-grid-3x3', idField: 'id_mesa', canDelete: false,
    fields: [
      { name: 'numero_mesa', label: 'Número de mesa', type: 'number', min: 1, required: true },
      { name: 'capacidad', label: 'Capacidad', type: 'number', min: 1, required: true },
      { name: 'estado', label: 'Estado', type: 'select', required: true, options: ['Disponible', 'Ocupada', 'Reservada'].map(value => ({ value, label: value })), format: 'badge' },
    ],
  },
  categorias: {
    resource: 'categorias', title: 'Categorías', subtitle: 'Organización del catálogo.', icon: 'bi-tags', idField: 'id_categoria', writeRoles: adminOnly,
    fields: [
      { name: 'nombre_categoria', label: 'Nombre', required: true },
      { name: 'descripcion', label: 'Descripción', type: 'textarea', fullWidth: true },
      { name: 'estado', label: 'Estado', type: 'select', required: true, options: activo, format: 'badge' },
    ],
  },
  productos: {
    resource: 'productos', title: 'Productos', subtitle: 'Carta, precios y disponibilidad.', icon: 'bi-egg-fried', idField: 'id_producto', writeRoles: adminOnly,
    fields: [
      { name: 'nombre_producto', label: 'Producto', required: true },
      { name: 'id_categoria', label: 'Categoría', type: 'select', min: 1, required: true, showInTable: false, lookup: {
        resource: 'categorias', valueKey: 'id_categoria',
        label: row => String(row['nombre_categoria']),
        filter: row => row['estado'] === 'Activo',
      } },
      { name: 'nombre_categoria', label: 'Categoría', editable: false, form: false },
      { name: 'precio', label: 'Precio', type: 'number', min: 0, step: .01, required: true, format: 'currency' },
      { name: 'cantidad_actual', label: 'Existencia', type: 'number', editable: false, form: false },
      { name: 'stock_minimo', label: 'Stock mínimo', type: 'number', editable: false, form: false },
      { name: 'disponibilidad', label: 'Disponibilidad', type: 'select', required: true, options: ['Disponible', 'No disponible'].map(value => ({ value, label: value })), format: 'badge' },
      { name: 'descripcion', label: 'Descripción', type: 'textarea', fullWidth: true },
    ],
  },
  reservaciones: {
    resource: 'reservaciones', title: 'Reservaciones', subtitle: 'Agenda y disponibilidad de mesas.', icon: 'bi-calendar-check', idField: 'id_reservacion', canDelete: false,
    fields: [
      { name: 'id_cliente', label: 'Cliente', type: 'select', required: true, showInTable: false, lookup: {
        resource: 'clientes', valueKey: 'id_cliente', label: clientLabel, filter: row => row['estado'] === 'Activo',
      } },
      { name: 'cliente', label: 'Cliente', editable: false, form: false },
      { name: 'id_mesa', label: 'Mesa', type: 'select', required: true, showInTable: false, lookup: {
        resource: 'mesas', valueKey: 'id_mesa',
        label: row => `Mesa ${row['numero_mesa']} · ${row['capacidad']} personas · ${row['estado']}`,
      } },
      { name: 'numero_mesa', label: 'Mesa', editable: false, form: false },
      { name: 'fecha_hora', label: 'Fecha y hora', type: 'datetime-local', required: true, format: 'date' },
      { name: 'cantidad_personas', label: 'Personas', type: 'number', required: true, min: 1 },
      { name: 'estado', label: 'Estado', type: 'select', required: true, options: ['Pendiente', 'Confirmada', 'Cancelada', 'Finalizada'].map(value => ({ value, label: value })), format: 'badge' },
    ],
    actions: [
      { label: 'Confirmar', icon: 'bi-check-lg', action: 'confirmar', class: 'btn-outline-success', confirm: '¿Confirmar la reservación?' },
      { label: 'Finalizar', icon: 'bi-flag', action: 'finalizar', class: 'btn-outline-primary', confirm: '¿Finalizar la reservación?' },
      { label: 'Cancelar', icon: 'bi-x-lg', action: 'cancelar', class: 'btn-outline-danger', confirm: '¿Cancelar la reservación?' },
    ],
  },
  ventas: {
    resource: 'ventas', title: 'Ventas', subtitle: 'Cuentas generadas y saldos pendientes.', icon: 'bi-cash-coin', idField: 'id_venta', canDelete: false, allowEdit: false, allowCreate: true,
    fields: [
      { name: 'id_pedido', label: 'Pedido', type: 'select', required: true, showInTable: false, lookup: {
        resource: 'pedidos', valueKey: 'id_pedido',
        label: row => `Pedido #${row['id_pedido']} · Mesa ${row['numero_mesa']} · ${row['fecha']} ${String(row['hora'] || '').slice(0, 5)} · ${money(row['total'])}`,
        filter: row => row['estado'] === 'Entregado' && !row['id_venta'],
      } },
      { name: 'pedido_folio', label: 'Pedido', editable: false, form: false },
      { name: 'cliente', label: 'Cliente', editable: false, form: false },
      { name: 'fecha', label: 'Fecha', editable: false, form: false, format: 'date' },
      { name: 'hora', label: 'Hora', editable: false, form: false },
      { name: 'numero_mesa', label: 'Mesa', editable: false, form: false },
      { name: 'total', label: 'Total', editable: false, form: false, format: 'currency' },
      { name: 'pagado', label: 'Pagado', editable: false, form: false, format: 'currency' },
      { name: 'saldo', label: 'Saldo', editable: false, form: false, format: 'currency' },
      { name: 'estado', label: 'Estado', editable: false, form: false, format: 'badge' },
    ],
    actions: [{ label: 'Cancelar', icon: 'bi-x-lg', action: 'cancelar', class: 'btn-outline-danger', confirm: '¿Cancelar la venta?', roles: ['Administrador'] }],
  },
  pagos: {
    resource: 'pagos', title: 'Pagos', subtitle: 'Cobranza y conciliación.', icon: 'bi-credit-card', idField: 'id_pago', canDelete: false, allowEdit: false,
    fields: [
      { name: 'id_venta', label: 'Venta', type: 'select', required: true, showInTable: false, lookup: {
        resource: 'ventas', valueKey: 'id_venta',
        label: row => `Venta #${row['id_venta']} · Pedido #${row['id_pedido']} · ${row['cliente'] || 'Consumidor general'} · ${money(row['total'])} total · ${money(row['saldo'])} pendiente`,
        filter: row => Number(row['saldo'] || 0) > 0 && row['estado'] !== 'Cancelada',
      } },
      { name: 'venta_folio', label: 'Venta', editable: false, form: false },
      { name: 'cliente', label: 'Cliente', editable: false, form: false },
      { name: 'total', label: 'Total venta', editable: false, form: false, format: 'currency' },
      { name: 'saldo', label: 'Saldo pendiente', editable: false, form: false, format: 'currency' },
      { name: 'monto', label: 'Monto', type: 'number', required: true, min: .01, format: 'currency' },
      { name: 'metodo_pago', label: 'Método', type: 'select', required: true, options: ['Efectivo', 'Tarjeta', 'Transferencia'].map(value => ({ value, label: value })) },
      { name: 'monto_recibido', label: 'Monto recibido', type: 'number', min: 0, showInTable: false },
      { name: 'fecha', label: 'Fecha', editable: false, form: false, format: 'date' },
      { name: 'hora', label: 'Hora', editable: false, form: false },
      { name: 'estado', label: 'Estado', editable: false, form: false, format: 'badge' },
    ],
    actions: [
      { label: 'Cambiar método', icon: 'bi-credit-card', action: 'cambiar_metodo', class: 'btn-outline-primary', roles: ['Administrador'] },
      { label: 'Cancelar', icon: 'bi-ban', action: 'cancelar', class: 'btn-outline-danger', confirm: '¿Cancelar este pago?', roles: ['Administrador'] },
    ],
  },
  inventario: {
    resource: 'inventario', title: 'Inventario', subtitle: 'Existencias y niveles de reposición.', icon: 'bi-box-seam', idField: 'id_inventario', canDelete: false, allowCreate: false, writeRoles: adminOnly,
    fields: [
      { name: 'id_producto', label: 'Producto', type: 'select', required: true, showInTable: false, editable: false, lookup: {
        resource: 'productos', valueKey: 'id_producto', label: row => String(row['nombre_producto']),
      } },
      { name: 'nombre_producto', label: 'Producto', editable: false, form: false },
      { name: 'nombre_categoria', label: 'Categoría', editable: false, form: false },
      { name: 'cantidad_actual', label: 'Existencia', editable: false, form: false },
      { name: 'stock_minimo', label: 'Stock mínimo', type: 'number', min: 0, required: true },
      { name: 'nivel', label: 'Nivel', editable: false, form: false, format: 'badge' },
      { name: 'fecha_actualizacion', label: 'Actualizado', editable: false, form: false, format: 'date' },
    ],
  },
  'movimientos-inventario': {
    resource: 'movimientos-inventario', title: 'Movimientos de inventario', subtitle: 'Entradas y salidas manuales.', icon: 'bi-arrow-left-right', idField: 'id_movimiento', canDelete: false, allowEdit: false, writeRoles: adminOnly,
    fields: [
      { name: 'id_producto', label: 'Producto', type: 'select', required: true, showInTable: false, lookup: {
        resource: 'productos', valueKey: 'id_producto', label: row => `${row['nombre_producto']} · existencias: ${row['cantidad_actual'] || 0}`,
      } },
      { name: 'nombre_producto', label: 'Producto', editable: false, form: false },
      { name: 'tipo_movimiento', label: 'Tipo', type: 'select', required: true, options: ['Entrada', 'Salida'].map(value => ({ value, label: value })), format: 'badge' },
      { name: 'cantidad', label: 'Cantidad', type: 'number', required: true, min: 1 },
      { name: 'motivo', label: 'Motivo', required: true },
      { name: 'fecha', label: 'Fecha', editable: false, form: false, format: 'date' },
    ],
  },
  proveedores: {
    resource: 'proveedores', title: 'Proveedores', subtitle: 'Datos de contacto comercial.', icon: 'bi-truck', idField: 'id_proveedor', writeRoles: adminOnly,
    fields: [
      { name: 'nombre_proveedor', label: 'Proveedor', required: true },
      { name: 'telefono', label: 'Teléfono', required: true },
      { name: 'correo', label: 'Correo', type: 'email' },
      { name: 'direccion', label: 'Dirección', type: 'textarea', fullWidth: true },
      { name: 'estado', label: 'Estado', type: 'select', required: true, options: activo, format: 'badge' },
    ],
  },
};
