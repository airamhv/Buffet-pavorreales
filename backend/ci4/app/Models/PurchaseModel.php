<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class PurchaseModel extends Model
{
    protected $table = 'tbl_compras';
    protected $primaryKey = 'id_compra';
    protected $allowedFields = ['fecha', 'total', 'estado', 'id_proveedor'];

    public function listing(): array
    {
        return $this->select('tbl_compras.*, p.nombre_proveedor')->join('tbl_proveedores p', 'p.id_proveedor=tbl_compras.id_proveedor')->orderBy('tbl_compras.fecha', 'DESC')->orderBy('tbl_compras.id_compra', 'DESC')->findAll();
    }

    public function detail(int $id): ?array
    {
        $purchase = $this->find($id);
        if ($purchase === null) return null;
        $purchase['detalles'] = $this->db->query('SELECT d.*,p.nombre_producto FROM tbl_detalle_compras d JOIN tbl_productos p ON p.id_producto=d.id_producto WHERE d.id_compra=?', [$id])->getResultArray();
        return $purchase;
    }
}
