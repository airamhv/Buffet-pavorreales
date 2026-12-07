<?php

declare(strict_types=1);

final class ReportController
{
    public static function index(string $type): void
    {
        $user = AuthMiddleware::user();
        $adminReports = ['compras', 'movimientos', 'usuarios'];
        if (in_array($type, $adminReports, true)) {
            AuthMiddleware::role('Administrador');
        }

        $from = self::dateFilter('desde', '2000-01-01');
        $to = self::dateFilter('hasta', '2099-12-31');
        $status = trim((string)($_GET['estado'] ?? ''));
        $category = filter_var($_GET['categoria'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $method = trim((string)($_GET['metodo_pago'] ?? ''));
        $db = Database::connection();
        $params = ['from' => $from, 'to' => $to];
        [$sql, $summary] = match ($type) {
            'ventas' => [
                'SELECT CONCAT("#",v.id_venta) venta,CONCAT("#",p.id_pedido) pedido,m.numero_mesa,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,v.fecha,v.hora,v.total,COALESCE(SUM(CASE WHEN g.estado="Completado" THEN g.monto ELSE 0 END),0) pagado,v.estado FROM tbl_ventas v JOIN tbl_pedidos p ON p.id_pedido=v.id_pedido JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente LEFT JOIN tbl_pagos g ON g.id_venta=v.id_venta WHERE v.fecha BETWEEN :from AND :to' . self::statusClause($status, 'v.estado') . ' GROUP BY v.id_venta ORDER BY v.fecha DESC,v.hora DESC',
                ['campo' => 'total', 'etiqueta' => 'Total vendido'],
            ],
            'pedidos' => [
                'SELECT CONCAT("#",p.id_pedido) pedido,m.numero_mesa,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,p.fecha,p.hora,p.estado,COALESCE(SUM(d.subtotal),0) total FROM tbl_pedidos p JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente LEFT JOIN tbl_detalle_pedidos d ON d.id_pedido=p.id_pedido WHERE p.fecha BETWEEN :from AND :to' . self::statusClause($status, 'p.estado') . ' GROUP BY p.id_pedido ORDER BY p.fecha DESC,p.hora DESC',
                ['campo' => 'total', 'etiqueta' => 'Total pedidos'],
            ],
            'productos' => [
                'SELECT p.nombre_producto,c.nombre_categoria,SUM(d.cantidad) cantidad,SUM(d.subtotal) importe FROM tbl_productos p JOIN tbl_categorias c ON c.id_categoria=p.id_categoria JOIN tbl_detalle_pedidos d ON d.id_producto=p.id_producto JOIN tbl_pedidos pe ON pe.id_pedido=d.id_pedido WHERE pe.fecha BETWEEN :from AND :to' . ($category ? ' AND c.id_categoria=:category' : '') . ' AND pe.estado<>"Cancelado" GROUP BY p.id_producto ORDER BY cantidad DESC',
                ['campo' => 'importe', 'etiqueta' => 'Total productos'],
            ],
            'clientes' => [
                'SELECT CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,c.correo,c.telefono,COUNT(DISTINCT p.id_pedido) pedidos,COALESCE(SUM(d.subtotal),0) total FROM tbl_clientes c LEFT JOIN tbl_pedidos p ON p.id_cliente=c.id_cliente AND p.fecha BETWEEN :from AND :to LEFT JOIN tbl_detalle_pedidos d ON d.id_pedido=p.id_pedido GROUP BY c.id_cliente ORDER BY total DESC',
                ['campo' => 'total', 'etiqueta' => 'Consumo clientes'],
            ],
            'inventario' => [
                'SELECT p.nombre_producto,i.cantidad_actual,i.stock_minimo,c.nombre_categoria,i.fecha_actualizacion FROM tbl_inventario i JOIN tbl_productos p ON p.id_producto=i.id_producto JOIN tbl_categorias c ON c.id_categoria=p.id_categoria WHERE DATE(i.fecha_actualizacion) BETWEEN :from AND :to' . ($category ? ' AND c.id_categoria=:category' : '') . ' ORDER BY i.cantidad_actual',
                ['campo' => 'cantidad_actual', 'etiqueta' => 'Unidades existentes'],
            ],
            'movimientos' => [
                'SELECT m.fecha,p.nombre_producto,m.tipo_movimiento,m.cantidad,m.motivo,CASE WHEN m.id_pedido IS NOT NULL THEN CONCAT("Pedido #",m.id_pedido) WHEN m.id_compra IS NOT NULL THEN CONCAT("Compra #",m.id_compra) ELSE "Manual" END origen FROM tbl_movimientos_inventario m JOIN tbl_productos p ON p.id_producto=m.id_producto WHERE DATE(m.fecha) BETWEEN :from AND :to ORDER BY m.fecha DESC',
                ['campo' => 'cantidad', 'etiqueta' => 'Unidades movidas'],
            ],
            'compras' => [
                'SELECT CONCAT("#",c.id_compra) compra,c.fecha,p.nombre_proveedor,c.total,c.estado FROM tbl_compras c JOIN tbl_proveedores p ON p.id_proveedor=c.id_proveedor WHERE c.fecha BETWEEN :from AND :to' . self::statusClause($status, 'c.estado') . ' ORDER BY c.fecha DESC',
                ['campo' => 'total', 'etiqueta' => 'Total comprado'],
            ],
            'pagos' => [
                'SELECT CONCAT("#",g.id_venta) venta,CONCAT("#",v.id_pedido) pedido,m.numero_mesa,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,g.fecha,g.hora,g.metodo_pago,g.monto,v.total,g.estado FROM tbl_pagos g JOIN tbl_ventas v ON v.id_venta=g.id_venta JOIN tbl_pedidos p ON p.id_pedido=v.id_pedido JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente WHERE g.fecha BETWEEN :from AND :to' . ($method !== '' ? ' AND g.metodo_pago=:method' : '') . self::statusClause($status, 'g.estado') . ' ORDER BY g.fecha DESC,g.hora DESC',
                ['campo' => 'monto', 'etiqueta' => 'Total pagado'],
            ],
            'reservaciones' => [
                'SELECT CONCAT("#",r.id_reservacion) reservacion,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,c.correo,c.telefono,m.numero_mesa,m.capacidad,r.fecha,r.hora,r.cantidad_personas,r.estado FROM tbl_reservaciones r JOIN tbl_mesas m ON m.id_mesa=r.id_mesa JOIN tbl_clientes c ON c.id_cliente=r.id_cliente WHERE r.fecha BETWEEN :from AND :to' . self::statusClause($status, 'r.estado') . ' ORDER BY r.fecha DESC,r.hora DESC',
                ['campo' => 'cantidad_personas', 'etiqueta' => 'Personas reservadas'],
            ],
            default => (JsonResponse::error('Tipo de reporte no válido.', 404)),
        };
        if ($category) {
            $params['category'] = $category;
        }
        if ($method !== '' && $type === 'pagos') {
            $params['method'] = $method;
        }
        if ($status !== '') {
            $params['status'] = $status;
        }
        $statement = $db->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll();
        $total = array_sum(array_map(fn($row) => (float)($row[$summary['campo']] ?? 0), $rows));
        JsonResponse::send(true, 'Reporte generado.', ['tipo' => $type, 'desde' => $from, 'hasta' => $to, 'filas' => $rows, 'total' => round($total, 2), 'etiqueta_total' => $summary['etiqueta']]);
    }

    private static function dateFilter(string $key, string $fallback): string
    {
        $value = trim((string)($_GET[$key] ?? ''));
        if ($value === '') {
            return $fallback;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : (JsonResponse::error("El filtro $key no es válido.", 422));
    }

    private static function statusClause(string $status, string $column): string
    {
        return $status === '' ? '' : " AND $column=:status";
    }
}
