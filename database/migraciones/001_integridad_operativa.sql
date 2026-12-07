USE buffet_los_pavorreales;

ALTER TABLE tbl_movimientos_inventario
    ADD COLUMN IF NOT EXISTS id_pedido INT NULL AFTER id_producto,
    ADD COLUMN IF NOT EXISTS id_compra INT NULL AFTER id_pedido;

ALTER TABLE tbl_movimientos_inventario
    ADD CONSTRAINT fk_movimiento_pedido FOREIGN KEY (id_pedido) REFERENCES tbl_pedidos(id_pedido),
    ADD CONSTRAINT fk_movimiento_compra FOREIGN KEY (id_compra) REFERENCES tbl_compras(id_compra),
    ADD CONSTRAINT uk_movimiento_pedido_producto UNIQUE (id_pedido, id_producto),
    ADD CONSTRAINT uk_movimiento_compra_producto UNIQUE (id_compra, id_producto);

CREATE INDEX IF NOT EXISTS ix_reservaciones_mesa_fecha_hora
    ON tbl_reservaciones (id_mesa, fecha, hora, estado);
CREATE INDEX IF NOT EXISTS ix_pedidos_fecha_estado
    ON tbl_pedidos (fecha, estado);
CREATE INDEX IF NOT EXISTS ix_ventas_fecha_estado
    ON tbl_ventas (fecha, estado);
CREATE INDEX IF NOT EXISTS ix_pagos_fecha_estado
    ON tbl_pagos (fecha, estado);
CREATE INDEX IF NOT EXISTS ix_movimientos_fecha
    ON tbl_movimientos_inventario (fecha);
CREATE INDEX IF NOT EXISTS ix_compras_fecha_estado
    ON tbl_compras (fecha, estado);
