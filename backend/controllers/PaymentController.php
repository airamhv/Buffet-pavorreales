<?php

declare(strict_types=1);

final class PaymentController extends BaseModel
{
    public static function index(): void
    {
        AuthMiddleware::user();
        $rows = self::db()->query(
            'SELECT g.*, CONCAT("#", g.id_venta) venta_folio, v.total, v.estado estado_venta,
                    CONCAT_WS(" ", c.nombre, c.apellido_paterno, c.apellido_materno) cliente,
                    v.total-COALESCE((SELECT SUM(g2.monto) FROM tbl_pagos g2 WHERE g2.id_venta=v.id_venta AND g2.estado="Completado"),0) saldo
             FROM tbl_pagos g JOIN tbl_ventas v ON v.id_venta=g.id_venta
             JOIN tbl_pedidos p ON p.id_pedido=v.id_pedido
             LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente
             ORDER BY g.fecha DESC,g.hora DESC,g.id_pago DESC'
        )->fetchAll();
        JsonResponse::send(true, 'Pagos consultados.', $rows);
    }

    public static function create(): void
    {
        AuthMiddleware::user();
        $input = Request::json();
        $saleId = Request::integer($input, 'id_venta');
        $amount = Request::decimal($input, 'monto');
        $method = Request::enum($input, 'metodo_pago', ['Efectivo', 'Tarjeta', 'Transferencia']);
        $received = (float)($input['monto_recibido'] ?? $amount);
        if ($received < $amount) {
            JsonResponse::error('El monto recibido no puede ser menor al monto del pago.', 422);
        }
        $db = self::db();
        $db->beginTransaction();
        try {
            $saleStatement = $db->prepare('SELECT * FROM tbl_ventas WHERE id_venta=:id FOR UPDATE');
            $saleStatement->execute(['id' => $saleId]);
            $sale = $saleStatement->fetch();
            if (!$sale || $sale['estado'] === 'Cancelada') {
                JsonResponse::error('La venta no existe o está cancelada.', 409);
            }
            $paidStatement = $db->prepare('SELECT COALESCE(SUM(monto),0) FROM tbl_pagos WHERE id_venta=:id AND estado="Completado"');
            $paidStatement->execute(['id' => $saleId]);
            $paid = (float)$paidStatement->fetchColumn();
            $balance = round((float)$sale['total'] - $paid, 2);
            if ($amount > $balance) {
                JsonResponse::error('El pago supera el saldo pendiente.', 409);
            }
            $db->prepare('INSERT INTO tbl_pagos (fecha,hora,monto,metodo_pago,estado,id_venta) VALUES (CURDATE(),CURTIME(),:amount,:method,"Completado",:sale)')
                ->execute(['amount' => $amount, 'method' => $method, 'sale' => $saleId]);
            $paymentId = (int)$db->lastInsertId();
            $newBalance = round($balance - $amount, 2);
            if ($newBalance <= 0) {
                $db->prepare('UPDATE tbl_ventas SET estado="Pagada" WHERE id_venta=:id')->execute(['id' => $saleId]);
                $db->prepare(
                    'UPDATE tbl_mesas m JOIN tbl_pedidos p ON p.id_mesa=m.id_mesa SET m.estado="Disponible" WHERE p.id_pedido=:order AND NOT EXISTS (SELECT 1 FROM tbl_pedidos p2 WHERE p2.id_mesa=m.id_mesa AND p2.id_pedido<>p.id_pedido AND p2.estado NOT IN ("Entregado","Cancelado"))'
                )->execute(['order' => $sale['id_pedido']]);
            }
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        JsonResponse::send(true, 'Pago registrado correctamente.', [
            'id_pago' => $paymentId,
            'saldo' => max(0, $newBalance),
            'cambio' => $method === 'Efectivo' ? max(0, round($received - $amount, 2)) : 0,
        ], [], 201);
    }

    public static function action(int $id): void
    {
        AuthMiddleware::role('Administrador');
        if (Request::enum(Request::json(), 'accion', ['cancelar']) !== 'cancelar') {
            JsonResponse::error('Acción inválida.', 422);
        }
        $payment = self::find('tbl_pagos', 'id_pago', $id);
        if ($payment['estado'] !== 'Completado') {
            JsonResponse::error('El pago no está disponible para cancelación.', 409);
        }
        $db = self::db();
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE tbl_pagos SET estado="Cancelado" WHERE id_pago=:id')->execute(['id' => $id]);
            $remaining = $db->prepare(
                'SELECT v.total,COALESCE(SUM(CASE WHEN g.estado="Completado" THEN g.monto ELSE 0 END),0) pagado FROM tbl_ventas v LEFT JOIN tbl_pagos g ON g.id_venta=v.id_venta WHERE v.id_venta=:id GROUP BY v.id_venta'
            );
            $remaining->execute(['id' => $payment['id_venta']]);
            $balance = $remaining->fetch();
            $state = round((float)$balance['pagado'], 2) >= round((float)$balance['total'], 2) ? 'Pagada' : 'Pendiente';
            $db->prepare('UPDATE tbl_ventas SET estado=:state WHERE id_venta=:id')->execute(['state' => $state, 'id' => $payment['id_venta']]);
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        JsonResponse::send(true, 'Pago cancelado y saldo recalculado.');
    }
}
