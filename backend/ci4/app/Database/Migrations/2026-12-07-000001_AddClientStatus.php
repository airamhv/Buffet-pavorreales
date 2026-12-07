<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddClientStatus extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('tbl_clientes', [
            'estado' => ['type' => 'ENUM', 'constraint' => ['Activo', 'Inactivo'], 'default' => 'Activo'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('tbl_clientes', 'estado');
    }
}
