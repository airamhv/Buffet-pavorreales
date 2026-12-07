<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use InvalidArgumentException;

final class CatalogModel extends Model
{
    private const DEFINITIONS = [
        'empleados' => ['tbl_empleados', 'id_empleado', ['nombre', 'apellido_paterno', 'apellido_materno', 'telefono', 'puesto', 'fecha_contratacion', 'estado', 'id_usuario']],
        'clientes' => ['tbl_clientes', 'id_cliente', ['nombre', 'apellido_paterno', 'apellido_materno', 'telefono', 'correo', 'estado']],
        'mesas' => ['tbl_mesas', 'id_mesa', ['numero_mesa', 'capacidad', 'estado']],
        'categorias' => ['tbl_categorias', 'id_categoria', ['nombre_categoria', 'descripcion', 'estado']],
        'productos' => ['tbl_productos', 'id_producto', ['nombre_producto', 'descripcion', 'precio', 'disponibilidad', 'id_categoria']],
        'proveedores' => ['tbl_proveedores', 'id_proveedor', ['nombre_proveedor', 'telefono', 'correo', 'direccion', 'estado']],
    ];

    public function __construct(string $resource)
    {
        if (! isset(self::DEFINITIONS[$resource])) throw new InvalidArgumentException('Recurso de catálogo inválido.');
        [$this->table, $this->primaryKey, $this->allowedFields] = self::DEFINITIONS[$resource];
        parent::__construct();
    }

    public function rows(string $resource): array
    {
        if ($resource === 'productos') {
            return $this->select('tbl_productos.*, c.nombre_categoria, COALESCE(i.cantidad_actual, 0) cantidad_actual, COALESCE(i.stock_minimo, 0) stock_minimo', false)
                ->join('tbl_categorias c', 'c.id_categoria=tbl_productos.id_categoria')
                ->join('tbl_inventario i', 'i.id_producto=tbl_productos.id_producto', 'left')
                ->orderBy('tbl_productos.nombre_producto')->findAll();
        }
        if ($resource === 'empleados') {
            return $this->select('tbl_empleados.*, u.usuario, u.tipo_usuario')
                ->join('tbl_usuarios u', 'u.id_usuario=tbl_empleados.id_usuario', 'left')
                ->orderBy('tbl_empleados.apellido_paterno')->orderBy('tbl_empleados.nombre')->findAll();
        }
        return $this->orderBy($this->primaryKey, 'DESC')->findAll();
    }
}
