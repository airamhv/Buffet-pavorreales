<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class ReportModel extends Model
{
    public function generate(string $type, string $from, string $to, string $status, ?int $category, string $method): array
    {
        $statusColumns = [
            'ventas' => 'v.estado', 'pedidos' => 'p.estado', 'compras' => 'c.estado',
            'pagos' => 'g.estado', 'reservaciones' => 'r.estado',
        ];
        $statusSql = $status !== '' && isset($statusColumns[$type]) ? ' AND ' . $statusColumns[$type] . '=:status:' : '';
        $categorySql = $category !== null && in_array($type, ['productos', 'inventario'], true) ? ' AND c.id_categoria=:category:' : '';
        $methodSql = $method !== '' && $type === 'pagos' ? ' AND g.metodo_pago=:method:' : '';

        [$sql, $field, $label] = match ($type) {
            'ventas' => [
                'SELECT CONCAT("#",v.id_venta) venta,CONCAT("#",p.id_pedido) pedido,m.numero_mesa,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,v.fecha,v.hora,v.total,COALESCE(SUM(CASE WHEN g.estado="Completado" THEN g.monto ELSE 0 END),0) pagado,v.estado FROM tbl_ventas v JOIN tbl_pedidos p ON p.id_pedido=v.id_pedido JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente LEFT JOIN tbl_pagos g ON g.id_venta=v.id_venta WHERE v.fecha BETWEEN :from: AND :to:' . $statusSql . ' GROUP BY v.id_venta ORDER BY v.fecha DESC,v.hora DESC',
                'total', 'Total vendido',
            ],
            'pedidos' => [
                'SELECT CONCAT("#",p.id_pedido) pedido,m.numero_mesa,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,p.fecha,p.hora,p.estado,COALESCE(SUM(d.subtotal),0) total FROM tbl_pedidos p JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente LEFT JOIN tbl_detalle_pedidos d ON d.id_pedido=p.id_pedido WHERE p.fecha BETWEEN :from: AND :to:' . $statusSql . ' GROUP BY p.id_pedido ORDER BY p.fecha DESC,p.hora DESC',
                'total', 'Total pedidos',
            ],
            'productos' => [
                'SELECT p.nombre_producto,c.nombre_categoria,SUM(d.cantidad) cantidad,SUM(d.subtotal) importe FROM tbl_productos p JOIN tbl_categorias c ON c.id_categoria=p.id_categoria JOIN tbl_detalle_pedidos d ON d.id_producto=p.id_producto JOIN tbl_pedidos pe ON pe.id_pedido=d.id_pedido WHERE pe.fecha BETWEEN :from: AND :to:' . $categorySql . ' AND pe.estado<>"Cancelado" GROUP BY p.id_producto ORDER BY cantidad DESC',
                'importe', 'Total productos',
            ],
            'clientes' => [
                'SELECT CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,c.correo,c.telefono,COUNT(DISTINCT p.id_pedido) pedidos,COALESCE(SUM(d.subtotal),0) total FROM tbl_clientes c LEFT JOIN tbl_pedidos p ON p.id_cliente=c.id_cliente AND p.fecha BETWEEN :from: AND :to: LEFT JOIN tbl_detalle_pedidos d ON d.id_pedido=p.id_pedido GROUP BY c.id_cliente ORDER BY total DESC',
                'total', 'Consumo clientes',
            ],
            'inventario' => [
                'SELECT p.nombre_producto,i.cantidad_actual,i.stock_minimo,c.nombre_categoria,i.fecha_actualizacion FROM tbl_inventario i JOIN tbl_productos p ON p.id_producto=i.id_producto JOIN tbl_categorias c ON c.id_categoria=p.id_categoria WHERE DATE(i.fecha_actualizacion) BETWEEN :from: AND :to:' . $categorySql . ' ORDER BY i.cantidad_actual',
                'cantidad_actual', 'Unidades existentes',
            ],
            'movimientos' => [
                'SELECT m.fecha,p.nombre_producto,m.tipo_movimiento,m.cantidad,m.motivo,CASE WHEN m.id_pedido IS NOT NULL THEN CONCAT("Pedido #",m.id_pedido) WHEN m.id_compra IS NOT NULL THEN CONCAT("Compra #",m.id_compra) ELSE "Manual" END origen FROM tbl_movimientos_inventario m JOIN tbl_productos p ON p.id_producto=m.id_producto WHERE DATE(m.fecha) BETWEEN :from: AND :to: ORDER BY m.fecha DESC',
                'cantidad', 'Unidades movidas',
            ],
            'compras' => [
                'SELECT CONCAT("#",c.id_compra) compra,c.fecha,p.nombre_proveedor,c.total,c.estado FROM tbl_compras c JOIN tbl_proveedores p ON p.id_proveedor=c.id_proveedor WHERE c.fecha BETWEEN :from: AND :to:' . $statusSql . ' ORDER BY c.fecha DESC',
                'total', 'Total comprado',
            ],
            'pagos' => [
                'SELECT CONCAT("#",g.id_venta) venta,CONCAT("#",v.id_pedido) pedido,m.numero_mesa,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,g.fecha,g.hora,g.metodo_pago,g.monto,v.total,g.estado FROM tbl_pagos g JOIN tbl_ventas v ON v.id_venta=g.id_venta JOIN tbl_pedidos p ON p.id_pedido=v.id_pedido JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente WHERE g.fecha BETWEEN :from: AND :to:' . $methodSql . $statusSql . ' ORDER BY g.fecha DESC,g.hora DESC',
                'monto', 'Total pagado',
            ],
            'reservaciones' => [
                'SELECT CONCAT("#",r.id_reservacion) reservacion,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,c.correo,c.telefono,m.numero_mesa,m.capacidad,r.fecha,r.hora,r.cantidad_personas,r.estado FROM tbl_reservaciones r JOIN tbl_mesas m ON m.id_mesa=r.id_mesa JOIN tbl_clientes c ON c.id_cliente=r.id_cliente WHERE r.fecha BETWEEN :from: AND :to:' . $statusSql . ' ORDER BY r.fecha DESC,r.hora DESC',
                'cantidad_personas', 'Personas reservadas',
            ],
        };
        $params = ['from' => $from, 'to' => $to];
        if ($statusSql !== '') $params['status'] = $status;
        if ($categorySql !== '') $params['category'] = $category;
        if ($methodSql !== '') $params['method'] = $method;
        $rows = $this->db->query($sql, $params)->getResultArray();
        $total = array_sum(array_map(static fn (array $row): float => (float) ($row[$field] ?? 0), $rows));

        return ['tipo' => $type, 'desde' => $from, 'hasta' => $to, 'filas' => $rows, 'total' => round($total, 2), 'etiqueta_total' => $label];
    }
}
