<?php

declare(strict_types=1);

final class DashboardController
{
    public static function index(): void
    {
        $user = AuthMiddleware::user();
        $db = Database::connection();
        $isAdmin = $user['tipo_usuario'] === 'Administrador';

        $cards = [
            'ventas_dia' => (float)$db->query('SELECT COALESCE(SUM(total),0) FROM tbl_ventas WHERE fecha=CURDATE() AND estado<>"Cancelada"')->fetchColumn(),
            'pedidos_activos' => (int)$db->query('SELECT COUNT(*) FROM tbl_pedidos WHERE estado IN ("Pendiente","En preparación")')->fetchColumn(),
            'reservaciones_dia' => (int)$db->query('SELECT COUNT(*) FROM tbl_reservaciones WHERE fecha=CURDATE() AND estado IN ("Pendiente","Confirmada")')->fetchColumn(),
            'mesas_disponibles' => (int)$db->query('SELECT COUNT(*) FROM tbl_mesas WHERE estado="Disponible"')->fetchColumn(),
            'mesas_ocupadas' => (int)$db->query('SELECT COUNT(*) FROM tbl_mesas WHERE estado="Ocupada"')->fetchColumn(),
            'mesas_reservadas' => (int)$db->query('SELECT COUNT(*) FROM tbl_mesas WHERE estado="Reservada"')->fetchColumn(),
            'productos_agotados' => (int)$db->query('SELECT COUNT(*) FROM tbl_inventario WHERE cantidad_actual=0')->fetchColumn(),
            'productos_stock_bajo' => (int)$db->query('SELECT COUNT(*) FROM tbl_inventario WHERE cantidad_actual>0 AND cantidad_actual<=stock_minimo')->fetchColumn(),
        ];
        $salesDaily = $db->query(
            'SELECT fecha, COALESCE(SUM(total),0) total FROM tbl_ventas WHERE estado<>"Cancelada" AND fecha>=DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY fecha ORDER BY fecha'
        )->fetchAll();
        $salesMonthly = $db->query(
            'SELECT DATE_FORMAT(fecha,"%Y-%m") periodo, COALESCE(SUM(total),0) total FROM tbl_ventas WHERE estado<>"Cancelada" AND fecha>=DATE_SUB(CURDATE(), INTERVAL 11 MONTH) GROUP BY periodo ORDER BY periodo'
        )->fetchAll();
        $topProducts = $db->query(
            'SELECT p.nombre_producto, SUM(d.cantidad) cantidad FROM tbl_detalle_pedidos d JOIN tbl_productos p ON p.id_producto=d.id_producto JOIN tbl_pedidos pe ON pe.id_pedido=d.id_pedido WHERE pe.estado<>"Cancelado" GROUP BY d.id_producto ORDER BY cantidad DESC LIMIT 8'
        )->fetchAll();
        $paymentMethods = $db->query(
            'SELECT metodo_pago, SUM(monto) total FROM tbl_pagos WHERE estado="Completado" GROUP BY metodo_pago'
        )->fetchAll();
        $recentOrders = $db->query(
            'SELECT p.id_pedido,p.fecha,p.hora,p.estado,m.numero_mesa,COALESCE(SUM(d.subtotal),0) total FROM tbl_pedidos p JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_detalle_pedidos d ON d.id_pedido=p.id_pedido GROUP BY p.id_pedido ORDER BY p.fecha DESC,p.hora DESC LIMIT 8'
        )->fetchAll();
        $upcoming = $db->query(
            'SELECT r.*,m.numero_mesa,CONCAT_WS(" ",c.nombre,c.apellido_paterno) cliente FROM tbl_reservaciones r JOIN tbl_mesas m ON m.id_mesa=r.id_mesa JOIN tbl_clientes c ON c.id_cliente=r.id_cliente WHERE r.estado IN ("Pendiente","Confirmada") AND TIMESTAMP(r.fecha,r.hora)>=NOW() ORDER BY r.fecha,r.hora LIMIT 8'
        )->fetchAll();
        $alerts = $db->query(
            'SELECT i.id_producto,p.nombre_producto,i.cantidad_actual,i.stock_minimo FROM tbl_inventario i JOIN tbl_productos p ON p.id_producto=i.id_producto WHERE i.cantidad_actual<=i.stock_minimo ORDER BY i.cantidad_actual LIMIT 12'
        )->fetchAll();

        JsonResponse::send(true, 'Dashboard consultado.', compact('cards', 'salesDaily', 'salesMonthly', 'topProducts', 'paymentMethods', 'recentOrders', 'upcoming', 'alerts') + ['admin' => $isAdmin]);
    }
}
