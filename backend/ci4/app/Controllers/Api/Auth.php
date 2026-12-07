<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

final class Auth extends BaseController
{
    public function csrf(): ResponseInterface
    {
        return $this->result(true, 'Token de seguridad generado.', ['token' => service('security')->getHash()]);
    }

    public function login(): ResponseInterface
    {
        $data = $this->request->getJSON(true);
        if (!is_array($data)) {
            return $this->result(false, 'El cuerpo JSON no es válido.', null, [], 422);
        }
        $validation = service('validation');
        if (!$validation->setRules([
            'usuario' => 'required|string|max_length[50]',
            'contrasena' => 'required|string|max_length[255]',
        ])->run($data)) {
            return $this->result(false, 'Revisa los datos del formulario.', null, $validation->getErrors(), 422);
        }
        $user = (new UserModel())->where('usuario', trim($data['usuario']))->first();
        if ($user === null || !password_verify($data['contrasena'], $user['contrasena'])) {
            return $this->result(false, 'Usuario o contraseña incorrectos.', null, [], 401);
        }
        if ($user['estado'] !== 'Activo') {
            return $this->result(false, 'La cuenta está inactiva. Contacta al administrador.', null, [], 403);
        }
        $sessionUser = [
            'id_usuario' => (int)$user['id_usuario'],
            'usuario' => $user['usuario'],
            'tipo_usuario' => $user['tipo_usuario'],
        ];
        session()->regenerate(true);
        session()->set('user', $sessionUser);
        return $this->result(true, 'Bienvenido al sistema.', $sessionUser);
    }

    public function me(): ResponseInterface
    {
        return $this->result(true, 'Sesión activa.', session()->get('user'));
    }

    public function logout(): ResponseInterface
    {
        session()->destroy();
        return $this->result(true, 'Sesión cerrada correctamente.');
    }

    private function result(bool $success, string $message, mixed $data = null, array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON([
            'success' => $success, 'message' => $message, 'data' => $data, 'errors' => $errors,
        ]);
    }
}
