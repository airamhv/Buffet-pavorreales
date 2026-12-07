<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class PaymentModel extends Model
{
    protected $table = 'tbl_pagos';
    protected $primaryKey = 'id_pago';
    protected $allowedFields = ['fecha', 'hora', 'monto', 'metodo_pago', 'estado', 'id_venta'];

    public function listing(): array
    {
        return $this->db->query('SELECT g.*,CONCAT("#",g.id_venta) venta_folio,v.total,v.estado estado_venta,CONCAT_WS(" ",c.nombre,c.apellido_paterno,c.apellido_materno) cliente,v.total-COALESCE((SELECT SUM(g2.monto) FROM tbl_pagos g2 WHERE g2.id_venta=v.id_venta AND g2.estado="Completado"),0) saldo FROM tbl_pagos g JOIN tbl_ventas v ON v.id_venta=g.id_venta JOIN tbl_pedidos p ON p.id_pedido=v.id_pedido LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente ORDER BY g.fecha DESC,g.hora DESC,g.id_pago DESC')->getResultArray();
    }
}
