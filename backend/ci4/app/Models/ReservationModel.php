<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class ReservationModel extends Model
{
    protected $table = 'tbl_reservaciones';
    protected $primaryKey = 'id_reservacion';
    protected $allowedFields = ['fecha', 'hora', 'cantidad_personas', 'estado', 'id_cliente', 'id_mesa'];

    public function listing(): array
    {
        return $this->select('tbl_reservaciones.*, CONCAT_WS(" ", c.nombre, c.apellido_paterno, c.apellido_materno) cliente, c.telefono, c.correo, m.numero_mesa, m.capacidad, m.estado estado_mesa', false)
            ->join('tbl_clientes c', 'c.id_cliente=tbl_reservaciones.id_cliente')
            ->join('tbl_mesas m', 'm.id_mesa=tbl_reservaciones.id_mesa')
            ->orderBy('tbl_reservaciones.fecha', 'DESC')->orderBy('tbl_reservaciones.hora', 'DESC')->findAll();
    }
}
