<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\MySQLi\Connection;
use RuntimeException;
use Throwable;

final class DeployDatabase extends BaseCommand
{
    protected $group = 'Deployment';
    protected $name = 'deploy:database';
    protected $description = 'Prepares the Railway database and runs pending migrations.';

    public function run(array $params): int
    {
        if (ENVIRONMENT !== 'production' || ! getenv('RAILWAY_ENVIRONMENT_ID')) {
            CLI::error('Este comando requiere un entorno de producción de Railway.');
            return EXIT_ERROR;
        }

        try {
            $db = db_connect();
            if (! $db instanceof Connection) {
                throw new RuntimeException('Se requiere MySQLi.');
            }
            $db->initialize();
            $connection = $db->connID;
            $lock = 'buffet_schema_' . substr(hash('sha256', $db->getDatabase()), 0, 40);
            if ((int) $connection->query("SELECT GET_LOCK('$lock', 60)")->fetch_row()[0] !== 1) {
                throw new RuntimeException('No se obtuvo el bloqueo de actualización del esquema.');
            }

            try {
                $schema = file_get_contents(ROOTPATH . 'deploy/schema.sql');
                if ($schema === false) {
                    throw new RuntimeException('No se pudo leer el esquema inicial.');
                }
                $tables = $db->listTables();
                if ($tables === []) {
                    $demo = getenv('DEPLOY_DEMO_DATA') === '1' ? file_get_contents(ROOTPATH . 'deploy/demo.sql') : '';
                    if ($demo === false || ! $connection->multi_query($schema . "\n" . $demo)) {
                        throw new RuntimeException('Falló la importación del esquema inicial.');
                    }
                    while ($connection->more_results()) {
                        if (! $connection->next_result()) {
                            throw new RuntimeException('La importación del esquema quedó incompleta.');
                        }
                    }
                    $tables = $db->listTables();
                }
                preg_match_all('/^CREATE TABLE (\w+)\s*\(/m', $schema, $expected);
                if (array_diff($expected[1], $tables) || ! $db->fieldExists('id_pedido', 'tbl_movimientos_inventario')
                    || ! $db->fieldExists('id_compra', 'tbl_movimientos_inventario')) {
                    throw new RuntimeException('La base no contiene el esquema operativo completo.');
                }
                if (! service('migrations')->latest()) {
                    throw new RuntimeException('Falló la migración de CodeIgniter.');
                }
            } finally {
                $connection->query("SELECT RELEASE_LOCK('$lock')");
            }
        } catch (Throwable $exception) {
            log_message('error', 'Actualización de esquema fallida: {type}', ['type' => $exception::class]);
            CLI::error($exception instanceof RuntimeException && $exception::class === RuntimeException
                ? $exception->getMessage()
                : 'Falló la actualización del esquema. Comprueba la conexión y el estado de las migraciones.');
            return EXIT_ERROR;
        }

        CLI::write('Esquema y migraciones verificados.', 'green');
        return EXIT_SUCCESS;
    }
}
