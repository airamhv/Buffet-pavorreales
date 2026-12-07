<?php

declare(strict_types=1);

final class SaleController extends BaseModel
{
    public static function index(): void
    {
        AuthMiddleware::user();
        $rows = self::db()->query(
            'SELECT v.*, CONCAT("#", v.id_pedido) pedido_folio, p.estado estado_pedido, m.numero_mesa,
                    CONCAT_WS(" ", c.nombre, c.apellido_paterno, c.apellido_materno) cliente,
                    COALESCE(SUM(CASE WHEN g.estado="Completado" THEN g.monto ELSE 0 END),0) pagado,
                    v.total-COALESCE(SUM(CASE WHEN g.estado="Completado" THEN g.monto ELSE 0 END),0) saldo
             FROM tbl_ventas v JOIN tbl_pedidos p ON p.id_pedido=v.id_pedido
             JOIN tbl_mesas m ON m.id_mesa=p.id_mesa
             LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente
             LEFT JOIN tbl_pagos g ON g.id_venta=v.id_venta
             GROUP BY v.id_venta ORDER BY v.fecha DESC, v.hora DESC'
        )->fetchAll();
        JsonResponse::send(true, 'Ventas consultadas.', $rows);
    }

    public static function create(): void
    {
        AuthMiddleware::user();
        $input = Request::json();
        $orderId = Request::integer($input, 'id_pedido');
        $db = self::db();
        $db->beginTransaction();
        try {
            $statement = $db->prepare(
                'SELECT p.estado, COALESCE(SUM(d.subtotal),0) total FROM tbl_pedidos p JOIN tbl_detalle_pedidos d ON d.id_pedido=p.id_pedido WHERE p.id_pedido=:id GROUP BY p.id_pedido FOR UPDATE'
            );
            $statement->execute(['id' => $orderId]);
            $order = $statement->fetch();
            if (!$order) {
                JsonResponse::error('El pedido no existe.', 404);
            }
            if ($order['estado'] !== 'Entregado') {
                JsonResponse::error('La venta solo puede generarse para pedidos entregados.', 409);
            }
            $duplicate = $db->prepare('SELECT id_venta FROM tbl_ventas WHERE id_pedido=:id');
            $duplicate->execute(['id' => $orderId]);
            if ($duplicate->fetchColumn()) {
                JsonResponse::error('Este pedido ya tiene una venta registrada.', 409);
            }
            $db->prepare('INSERT INTO tbl_ventas (fecha,hora,total,estado,id_pedido) VALUES (CURDATE(),CURTIME(),:total,"Pendiente",:id)')
                ->execute(['total' => round((float)$order['total'], 2), 'id' => $orderId]);
            $saleId = (int)$db->lastInsertId();
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        JsonResponse::send(true, 'Venta generada correctamente.', self::find('tbl_ventas', 'id_venta', $saleId), [], 201);
    }

    public static function action(int $id): void
    {
        AuthMiddleware::role('Administrador');
        $input = Request::json();
        if (Request::enum($input, 'accion', ['cancelar']) !== 'cancelar') {
            JsonResponse::error('Acción inválida.', 422);
        }
        $sale = self::find('tbl_ventas', 'id_venta', $id);
        if ($sale['estado'] === 'Pagada') {
            JsonResponse::error('No se puede cancelar una venta pagada.', 409);
        }
        self::db()->prepare('UPDATE tbl_ventas SET estado="Cancelada" WHERE id_venta=:id')->execute(['id' => $id]);
        JsonResponse::send(true, 'Venta cancelada.');
    }
}
