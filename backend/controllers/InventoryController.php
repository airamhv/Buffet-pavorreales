<?php

declare(strict_types=1);

final class InventoryController extends BaseModel
{
    public static function index(): void
    {
        AuthMiddleware::user();
        $rows = self::db()->query(
            'SELECT i.*, p.nombre_producto, p.disponibilidad, c.nombre_categoria,
                    CASE WHEN i.cantidad_actual=0 THEN "Agotado" WHEN i.cantidad_actual<=i.stock_minimo THEN "Stock bajo" ELSE "Normal" END nivel
             FROM tbl_inventario i JOIN tbl_productos p ON p.id_producto=i.id_producto JOIN tbl_categorias c ON c.id_categoria=p.id_categoria ORDER BY p.nombre_producto'
        )->fetchAll();
        JsonResponse::send(true, 'Inventario consultado.', $rows);
    }

    public static function configure(): void
    {
        AuthMiddleware::role('Administrador');
        $input = Request::json();
        $product = Request::integer($input, 'id_producto');
        $minimum = Request::integer($input, 'stock_minimo', 0);
        $statement = self::db()->prepare('UPDATE tbl_inventario SET stock_minimo=:minimum, fecha_actualizacion=NOW() WHERE id_producto=:product');
        $statement->execute(['minimum' => $minimum, 'product' => $product]);
        if ($statement->rowCount() === 0) {
            JsonResponse::error('El producto no tiene inventario inicial.', 404);
        }
        JsonResponse::send(true, 'Stock mínimo actualizado.');
    }

    public static function movements(): void
    {
        AuthMiddleware::user();
        $rows = self::db()->query(
            'SELECT m.*, p.nombre_producto FROM tbl_movimientos_inventario m JOIN tbl_productos p ON p.id_producto=m.id_producto ORDER BY m.fecha DESC,m.id_movimiento DESC'
        )->fetchAll();
        JsonResponse::send(true, 'Movimientos consultados.', $rows);
    }

    public static function createMovement(): void
    {
        AuthMiddleware::role('Administrador');
        $input = Request::json();
        $product = Request::integer($input, 'id_producto');
        $type = Request::enum($input, 'tipo_movimiento', ['Entrada', 'Salida']);
        $quantity = Request::integer($input, 'cantidad');
        $reason = Request::requiredString($input, 'motivo', 150);
        $db = self::db();
        $db->beginTransaction();
        try {
            $stock = $db->prepare('SELECT cantidad_actual FROM tbl_inventario WHERE id_producto=:id FOR UPDATE');
            $stock->execute(['id' => $product]);
            $current = $stock->fetchColumn();
            if ($current === false) {
                JsonResponse::error('El producto no tiene inventario inicial.', 404);
            }
            if ($type === 'Salida' && (int)$current < $quantity) {
                JsonResponse::error('La salida dejaría existencias negativas.', 409);
            }
            $sign = $type === 'Entrada' ? '+' : '-';
            $db->prepare("UPDATE tbl_inventario SET cantidad_actual=cantidad_actual $sign :quantity, fecha_actualizacion=NOW() WHERE id_producto=:id")
                ->execute(['quantity' => $quantity, 'id' => $product]);
            $db->prepare('INSERT INTO tbl_movimientos_inventario (tipo_movimiento,cantidad,fecha,motivo,id_producto) VALUES (:type,:quantity,NOW(),:reason,:id)')
                ->execute(['type' => $type, 'quantity' => $quantity, 'reason' => $reason, 'id' => $product]);
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        JsonResponse::send(true, 'Movimiento registrado y existencias actualizadas.', null, [], 201);
    }
}
