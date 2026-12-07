export interface ApiResponse<T> {
  success: boolean;
  message: string;
  data: T;
  errors?: Record<string, string[] | string>;
}

export interface Usuario {
  id_usuario: number;
  usuario: string;
  contrasena?: string;
  tipo_usuario: 'Administrador' | 'Empleado';
  estado: 'Activo' | 'Inactivo';
  empleado?: string;
  id_empleado?: number | null;
}

export interface Empleado {
  id_empleado: number;
  nombre: string;
  apellido_paterno: string;
  apellido_materno?: string | null;
  telefono?: string | null;
  puesto: string;
  fecha_contratacion: string;
  estado: 'Activo' | 'Inactivo';
  id_usuario?: number | null;
  usuario?: string | null;
  tipo_usuario?: Usuario['tipo_usuario'] | null;
}
export interface Cliente { id_cliente: number; nombre: string; apellido_paterno: string; apellido_materno?: string | null; telefono: string; correo?: string | null; }
export interface Mesa { id_mesa: number; numero_mesa: number; capacidad: number; estado: 'Disponible' | 'Ocupada' | 'Reservada'; }
export interface Categoria { id_categoria: number; nombre_categoria: string; descripcion?: string | null; estado: 'Activo' | 'Inactivo'; }
export interface Producto { id_producto: number; nombre_producto: string; descripcion?: string | null; precio: number; disponibilidad: 'Disponible' | 'No disponible'; id_categoria: number; nombre_categoria?: string; cantidad_actual?: number; stock_minimo?: number; }
export interface Reservacion { id_reservacion: number; fecha: string; hora: string; cantidad_personas: number; estado: 'Pendiente' | 'Confirmada' | 'Cancelada' | 'Finalizada'; id_cliente: number; id_mesa: number; cliente?: string; numero_mesa?: number; capacidad?: number; telefono?: string; }
export interface DetallePedido { id_detalle_pedido?: number; id_producto: number; nombre_producto?: string; cantidad: number; precio_unitario?: number; subtotal?: number; id_pedido?: number; }
export interface Pedido { id_pedido: number; fecha: string; hora: string; estado: 'Pendiente' | 'En preparación' | 'Listo' | 'Entregado' | 'Cancelado'; id_mesa: number; id_cliente?: number | null; numero_mesa?: number; cliente?: string; total?: number; detalles?: DetallePedido[]; }
export interface Venta { id_venta: number; fecha: string; hora: string; total: number; estado: 'Pendiente' | 'Pagada' | 'Cancelada'; id_pedido: number; pagado?: number; saldo?: number; numero_mesa?: number; estado_pedido?: string; }
export interface Pago { id_pago: number; fecha: string; hora: string; monto: number; metodo_pago: 'Efectivo' | 'Tarjeta' | 'Transferencia'; estado: 'Pendiente' | 'Completado' | 'Cancelado'; id_venta: number; total?: number; estado_venta?: string; }
export interface Inventario { id_inventario: number; cantidad_actual: number; stock_minimo: number; fecha_actualizacion: string; id_producto: number; nombre_producto?: string; disponibilidad?: Producto['disponibilidad']; nombre_categoria?: string; nivel?: 'Agotado' | 'Stock bajo' | 'Normal'; }
export interface MovimientoInventario { id_movimiento: number; tipo_movimiento: 'Entrada' | 'Salida'; cantidad: number; fecha: string; motivo?: string | null; id_producto: number; nombre_producto?: string; id_pedido?: number | null; id_compra?: number | null; }
export interface Proveedor { id_proveedor: number; nombre_proveedor: string; telefono: string; correo?: string | null; direccion?: string | null; estado: 'Activo' | 'Inactivo'; }
export interface DetalleCompra { id_detalle_compra?: number; id_compra?: number; id_producto: number; cantidad: number; costo_unitario: number; subtotal?: number; nombre_producto?: string; }
export interface Compra { id_compra: number; fecha: string; total: number; estado: 'Pendiente' | 'Completada' | 'Cancelada'; id_proveedor: number; nombre_proveedor?: string; detalles?: DetalleCompra[]; }
