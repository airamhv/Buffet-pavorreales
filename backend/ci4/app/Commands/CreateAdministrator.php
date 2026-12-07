<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

final class CreateAdministrator extends BaseCommand
{
    protected $group = 'Deployment';
    protected $name = 'deploy:admin';
    protected $description = 'Creates the initial administrator using a password supplied on stdin.';
    protected $usage = 'deploy:admin <username>';

    public function run(array $params): int
    {
        if (ENVIRONMENT !== 'production' || ! getenv('RAILWAY_ENVIRONMENT_ID')) {
            CLI::error('Este comando requiere un entorno de producción de Railway.');
            return EXIT_ERROR;
        }

        $username = $params[0] ?? '';
        $password = rtrim(fgets(STDIN) ?: '', "\r\n");
        if (! preg_match('/\A[a-zA-Z0-9_.-]{3,50}\z/', $username) || strlen($password) < 16 || strlen($password) > 72) {
            CLI::error('Indica un usuario válido y una contraseña de 16 a 72 bytes por stdin.');
            return EXIT_ERROR;
        }

        try {
            $users = new UserModel();
            if ($users->where('tipo_usuario', 'Administrador')->countAllResults() !== 0) {
                CLI::error('Ya existe un administrador. Gestiona las cuentas desde el módulo Usuarios.');
                return EXIT_ERROR;
            }
            if ($users->insert([
                'usuario' => $username,
                'contrasena' => password_hash($password, PASSWORD_DEFAULT),
                'tipo_usuario' => 'Administrador',
                'estado' => 'Activo',
            ]) === false) {
                CLI::error('No se pudo crear el administrador.');
                return EXIT_ERROR;
            }
        } catch (Throwable) {
            CLI::error('No se pudo crear el administrador.');
            return EXIT_ERROR;
        }

        CLI::write('Administrador creado.', 'green');
        return EXIT_SUCCESS;
    }
}
