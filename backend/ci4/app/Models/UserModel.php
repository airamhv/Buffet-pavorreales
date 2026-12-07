<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class UserModel extends Model
{
    protected $table = 'tbl_usuarios';
    protected $primaryKey = 'id_usuario';
    protected $returnType = 'array';
    protected $allowedFields = ['usuario', 'contrasena', 'tipo_usuario', 'estado'];
}
