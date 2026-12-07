/*   USUARIOS*/
CREATE TABLE tbl_usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    contrasena VARCHAR(255) NOT NULL,
    tipo_usuario ENUM('Administrador', 'Empleado') NOT NULL,
    estado ENUM('Activo', 'Inactivo') NOT NULL
);
/*    EMPLEADOS  */
CREATE TABLE tbl_empleados (
    id_empleado INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL,
    apellido_paterno VARCHAR(50) NOT NULL,
    apellido_materno VARCHAR(50),
    telefono VARCHAR(15),
    puesto VARCHAR(50) NOT NULL,
    fecha_contratacion DATE NOT NULL,
    estado ENUM('Activo', 'Inactivo') NOT NULL,
    id_usuario INT UNIQUE,

    CONSTRAINT fk_empleado_usuario
        FOREIGN KEY (id_usuario)
        REFERENCES tbl_usuarios(id_usuario)
);
/*  CLIENTES*/
CREATE TABLE tbl_clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL,
    apellido_paterno VARCHAR(50) NOT NULL,
    apellido_materno VARCHAR(50),
    telefono VARCHAR(15) NOT NULL,
    correo VARCHAR(100)
);
/* MESAS */
CREATE TABLE tbl_mesas (
    id_mesa INT AUTO_INCREMENT PRIMARY KEY,
    numero_mesa INT NOT NULL UNIQUE,
    capacidad INT NOT NULL,
    estado ENUM(
        'Disponible',
        'Ocupada',
        'Reservada'
    ) NOT NULL
);
/* CATEGORIAS */
CREATE TABLE tbl_categorias (
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    nombre_categoria VARCHAR(50) NOT NULL UNIQUE,
    descripcion VARCHAR(150),
    estado ENUM('Activo', 'Inactivo') NOT NULL
);
/*PRODUCTOS */
CREATE TABLE tbl_productos (
    id_producto INT AUTO_INCREMENT PRIMARY KEY,
    nombre_producto VARCHAR(100) NOT NULL,
    descripcion VARCHAR(200),
    precio DECIMAL(10,2) NOT NULL,
    disponibilidad ENUM(
        'Disponible',
        'No disponible'
    ) NOT NULL,
    id_categoria INT NOT NULL,
    CONSTRAINT fk_producto_categoria
        FOREIGN KEY (id_categoria)
        REFERENCES tbl_categorias(id_categoria)
);
/* RESERVACIONES*/
CREATE TABLE tbl_reservaciones (
    id_reservacion INT AUTO_INCREMENT PRIMARY KEY,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    cantidad_personas INT NOT NULL,
    estado ENUM(
        'Pendiente',
        'Confirmada',
        'Cancelada',
        'Finalizada'
    ) NOT NULL,
    id_cliente INT NOT NULL,
    id_mesa INT NOT NULL,
    CONSTRAINT fk_reservacion_cliente
        FOREIGN KEY (id_cliente)
        REFERENCES tbl_clientes(id_cliente),
    CONSTRAINT fk_reservacion_mesa
        FOREIGN KEY (id_mesa)
        REFERENCES tbl_mesas(id_mesa)
);
/* PEDIDOS */
CREATE TABLE tbl_pedidos (
    id_pedido INT AUTO_INCREMENT PRIMARY KEY,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    estado ENUM(
        'Pendiente',
        'En preparación',
        'Listo',
        'Entregado',
        'Cancelado'
    ) NOT NULL,
    id_mesa INT NOT NULL,
    id_cliente INT,
    CONSTRAINT fk_pedido_mesa
        FOREIGN KEY (id_mesa)
        REFERENCES tbl_mesas(id_mesa),
    CONSTRAINT fk_pedido_cliente
        FOREIGN KEY (id_cliente)
        REFERENCES tbl_clientes(id_cliente)
);
/*  DETALLE DE PEDIDOS*/
CREATE TABLE tbl_detalle_pedidos (
    id_detalle_pedido INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_producto INT NOT NULL,
    cantidad INT NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_detalle_pedido
        FOREIGN KEY (id_pedido)
        REFERENCES tbl_pedidos(id_pedido),
    CONSTRAINT fk_detalle_producto
        FOREIGN KEY (id_producto)
        REFERENCES tbl_productos(id_producto)
);
/*  VENTAS*/
CREATE TABLE tbl_ventas (
    id_venta INT AUTO_INCREMENT PRIMARY KEY,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    estado ENUM(
        'Pendiente',
        'Pagada',
        'Cancelada'
    ) NOT NULL,
    id_pedido INT NOT NULL UNIQUE,
    CONSTRAINT fk_venta_pedido
        FOREIGN KEY (id_pedido)
        REFERENCES tbl_pedidos(id_pedido)
);
/* PAGOS */
CREATE TABLE tbl_pagos (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    metodo_pago ENUM(
        'Efectivo',
        'Tarjeta',
        'Transferencia'
    ) NOT NULL,
    estado ENUM(
        'Pendiente',
        'Completado',
        'Cancelado'
    ) NOT NULL,
    id_venta INT NOT NULL,
    CONSTRAINT fk_pago_venta
        FOREIGN KEY (id_venta)
        REFERENCES tbl_ventas(id_venta)
);
/*INVENTARIO*/
CREATE TABLE tbl_inventario (
    id_inventario INT AUTO_INCREMENT PRIMARY KEY,
    cantidad_actual INT NOT NULL,
    stock_minimo INT NOT NULL,
    fecha_actualizacion DATETIME NOT NULL,
    id_producto INT NOT NULL UNIQUE,
    CONSTRAINT fk_inventario_producto
        FOREIGN KEY (id_producto)
        REFERENCES tbl_productos(id_producto)
);
/* MOVIMIENTOS DE INVENTARIO */
CREATE TABLE tbl_movimientos_inventario (
    id_movimiento INT AUTO_INCREMENT PRIMARY KEY,
    tipo_movimiento ENUM(
        'Entrada',
        'Salida'
    ) NOT NULL,
    cantidad INT NOT NULL,
    fecha DATETIME NOT NULL,
    motivo VARCHAR(150),
    id_producto INT NOT NULL,
    CONSTRAINT fk_movimiento_producto
        FOREIGN KEY (id_producto)
        REFERENCES tbl_productos(id_producto)
);
/* PROVEEDORES */
CREATE TABLE tbl_proveedores (
    id_proveedor INT AUTO_INCREMENT PRIMARY KEY,
    nombre_proveedor VARCHAR(100) NOT NULL,
    telefono VARCHAR(15) NOT NULL,
    correo VARCHAR(100),
    direccion VARCHAR(200),
    estado ENUM(
        'Activo',
        'Inactivo'
    ) NOT NULL
);
/* COMPRAS */
CREATE TABLE tbl_compras (
    id_compra INT AUTO_INCREMENT PRIMARY KEY,
    fecha DATE NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    estado ENUM(
        'Pendiente',
        'Completada',
        'Cancelada'
    ) NOT NULL,
    id_proveedor INT NOT NULL,
    CONSTRAINT fk_compra_proveedor
        FOREIGN KEY (id_proveedor)
        REFERENCES tbl_proveedores(id_proveedor)
);
/* DETALLE DE COMPRAS */
CREATE TABLE tbl_detalle_compras (
    id_detalle_compra INT AUTO_INCREMENT PRIMARY KEY,
    id_compra INT NOT NULL,
    id_producto INT NOT NULL,
    cantidad INT NOT NULL,
    costo_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_detalle_compra
        FOREIGN KEY (id_compra)
        REFERENCES tbl_compras(id_compra),
    CONSTRAINT fk_detalle_compra_producto
        FOREIGN KEY (id_producto)
        REFERENCES tbl_productos(id_producto)
);

ALTER TABLE tbl_movimientos_inventario
    ADD COLUMN id_pedido INT NULL AFTER id_producto,
    ADD COLUMN id_compra INT NULL AFTER id_pedido;

ALTER TABLE tbl_movimientos_inventario
    ADD CONSTRAINT fk_movimiento_pedido FOREIGN KEY (id_pedido) REFERENCES tbl_pedidos(id_pedido),
    ADD CONSTRAINT fk_movimiento_compra FOREIGN KEY (id_compra) REFERENCES tbl_compras(id_compra),
    ADD CONSTRAINT uk_movimiento_pedido_producto UNIQUE (id_pedido, id_producto),
    ADD CONSTRAINT uk_movimiento_compra_producto UNIQUE (id_compra, id_producto);

CREATE INDEX ix_reservaciones_mesa_fecha_hora
    ON tbl_reservaciones (id_mesa, fecha, hora, estado);
CREATE INDEX ix_pedidos_fecha_estado
    ON tbl_pedidos (fecha, estado);
CREATE INDEX ix_ventas_fecha_estado
    ON tbl_ventas (fecha, estado);
CREATE INDEX ix_pagos_fecha_estado
    ON tbl_pagos (fecha, estado);
CREATE INDEX ix_movimientos_fecha
    ON tbl_movimientos_inventario (fecha);
CREATE INDEX ix_compras_fecha_estado
    ON tbl_compras (fecha, estado);

CREATE TABLE api_idempotency (
    id_usuario INT NOT NULL,
    key_hash CHAR(64) NOT NULL,
    request_hash VARCHAR(255) NOT NULL,
    response_status SMALLINT DEFAULT NULL,
    response_body MEDIUMTEXT DEFAULT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (key_hash),
    KEY id_usuario (id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
