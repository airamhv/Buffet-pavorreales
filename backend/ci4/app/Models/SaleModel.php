<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class SaleModel extends Model
{
    protected $table = 'tbl_ventas';
    protected $primaryKey = 'id_venta';
    protected $allowedFields = ['fecha', 'hora', 'total', 'estado', 'id_pedido'];

    public function listing(): array
    {
        return $this->db->query('SELECT v.*,CONCAT("#",v.id_pedido) pedido_folio,p.estado estado_pedido,m.numero_mesa,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,COALESCE(SUM(CASE WHEN g.estado="Completado" THEN g.monto ELSE 0 END),0) pagado,v.total-COALESCE(SUM(CASE WHEN g.estado="Completado" THEN g.monto ELSE 0 END),0) saldo FROM tbl_ventas v JOIN tbl_pedidos p ON p.id_pedido=v.id_pedido JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente LEFT JOIN tbl_pagos g ON g.id_venta=v.id_venta GROUP BY v.id_venta ORDER BY v.fecha DESC,v.hora DESC')->getResultArray();
    }
}
