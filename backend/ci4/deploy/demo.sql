START TRANSACTION;

INSERT INTO tbl_categorias (nombre_categoria, descripcion, estado)
VALUES ('Comidas', 'Platillos principales de demostración', 'Activo');

INSERT INTO tbl_productos (nombre_producto, descripcion, precio, disponibilidad, id_categoria)
VALUES ('Platillo de la casa', 'Producto de demostración', 145.00, 'Disponible', LAST_INSERT_ID());

INSERT INTO tbl_inventario (cantidad_actual, stock_minimo, fecha_actualizacion, id_producto)
VALUES (30, 5, NOW(), LAST_INSERT_ID());

INSERT INTO tbl_mesas (numero_mesa, capacidad, estado)
VALUES (1, 2, 'Disponible'), (2, 4, 'Disponible'), (3, 6, 'Disponible');

COMMIT;
