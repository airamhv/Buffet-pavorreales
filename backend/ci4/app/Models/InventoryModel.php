<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class InventoryModel extends Model
{
    protected $table = 'tbl_inventario';
    protected $primaryKey = 'id_inventario';
    protected $allowedFields = ['cantidad_actual', 'stock_minimo', 'fecha_actualizacion', 'id_producto'];

    public function listing(): array
    {
        return $this->select('tbl_inventario.*, p.nombre_producto, p.disponibilidad, c.nombre_categoria, CASE WHEN tbl_inventario.cantidad_actual=0 THEN "Agotado" WHEN tbl_inventario.cantidad_actual<=tbl_inventario.stock_minimo THEN "Stock bajo" ELSE "Normal" END nivel', false)
            ->join('tbl_productos p', 'p.id_producto=tbl_inventario.id_producto')
            ->join('tbl_categorias c', 'c.id_categoria=p.id_categoria')
            ->orderBy('p.nombre_producto')->findAll();
    }

    public function movements(): array
    {
        return $this->db->table('tbl_movimientos_inventario m')
            ->select('m.*, p.nombre_producto')
            ->join('tbl_productos p', 'p.id_producto=m.id_producto')
            ->orderBy('m.fecha', 'DESC')->orderBy('m.id_movimiento', 'DESC')->get()->getResultArray();
    }
}
