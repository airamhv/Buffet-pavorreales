<?php

declare(strict_types=1);

abstract class BaseModel
{
    protected static function db(): PDO
    {
        return Database::connection();
    }

    protected static function find(string $table, string $key, int $id): array
    {
        $allowed = [
            'tbl_usuarios' => 'id_usuario',
            'tbl_empleados' => 'id_empleado',
            'tbl_clientes' => 'id_cliente',
            'tbl_mesas' => 'id_mesa',
            'tbl_categorias' => 'id_categoria',
            'tbl_productos' => 'id_producto',
            'tbl_reservaciones' => 'id_reservacion',
            'tbl_pedidos' => 'id_pedido',
            'tbl_ventas' => 'id_venta',
            'tbl_pagos' => 'id_pago',
            'tbl_inventario' => 'id_inventario',
            'tbl_movimientos_inventario' => 'id_movimiento',
            'tbl_proveedores' => 'id_proveedor',
            'tbl_compras' => 'id_compra',
        ];
        if (($allowed[$table] ?? null) !== $key) {
            throw new InvalidArgumentException('Consulta no permitida.');
        }
        $statement = self::db()->prepare("SELECT * FROM $table WHERE $key = :id");
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        if (!$row) {
            JsonResponse::error('El registro solicitado no existe.', 404);
        }
        return $row;
    }
}
