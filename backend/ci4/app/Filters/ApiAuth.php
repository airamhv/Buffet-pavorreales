<?php

declare(strict_types=1);

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class ApiAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = session()->get('user');
        $account = is_array($user) && isset($user['id_usuario'])
            ? (new UserModel())->find((int) $user['id_usuario'])
            : null;
        if ($account === null || $account['estado'] !== 'Activo') {
            session()->remove('user');
            return service('response')->setStatusCode(401)->setJSON([
                'success' => false,
                'message' => 'Tu sesión no está activa. Inicia sesión nuevamente.',
                'data' => null,
                'errors' => [],
            ]);
        }
        $user = [
            'id_usuario' => (int) $account['id_usuario'],
            'usuario' => $account['usuario'],
            'tipo_usuario' => $account['tipo_usuario'],
        ];
        session()->set('user', $user);
        if (is_array($arguments) && $arguments !== [] && !in_array($user['tipo_usuario'] ?? null, $arguments, true)) {
            return service('response')->setStatusCode(403)->setJSON([
                'success' => false,
                'message' => 'No tienes permisos para realizar esta operación.',
                'data' => null,
                'errors' => [],
            ]);
        }
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
