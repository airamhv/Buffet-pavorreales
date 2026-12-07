<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class OrderModel extends Model
{
    protected $table = 'tbl_pedidos';
    protected $primaryKey = 'id_pedido';
    protected $allowedFields = ['fecha', 'hora', 'estado', 'id_mesa', 'id_cliente'];

    public function listing(): array
    {
        return $this->db->query('SELECT p.*, m.numero_mesa, CONCAT_WS(" ", c.nombre, c.apellido_paterno, c.apellido_materno) cliente, v.id_venta, COALESCE(SUM(d.subtotal),0) total FROM tbl_pedidos p JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente LEFT JOIN tbl_ventas v ON v.id_pedido=p.id_pedido LEFT JOIN tbl_detalle_pedidos d ON d.id_pedido=p.id_pedido GROUP BY p.id_pedido ORDER BY p.fecha DESC,p.hora DESC')->getResultArray();
    }

    public function detail(int $id): ?array
    {
        $order = $this->db->query('SELECT p.*, m.numero_mesa, CONCAT_WS(" ",c.nombre,c.apellido_paterno) cliente FROM tbl_pedidos p JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente WHERE p.id_pedido=?', [$id])->getRowArray();
        if ($order === null) return null;
        $order['detalles'] = $this->db->query('SELECT d.*,p.nombre_producto FROM tbl_detalle_pedidos d JOIN tbl_productos p ON p.id_producto=d.id_producto WHERE d.id_pedido=?', [$id])->getResultArray();
        $order['total'] = array_sum(array_map(static fn (array $row): float => (float) $row['subtotal'], $order['detalles']));
        return $order;
    }
}
