<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\UserModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;

final class Users extends BaseController
{
    public function index(): ResponseInterface
    {
        $rows = (new UserModel())
            ->select('tbl_usuarios.id_usuario, tbl_usuarios.usuario, tbl_usuarios.tipo_usuario, tbl_usuarios.estado, e.id_empleado, CONCAT_WS(" ", e.nombre, e.apellido_paterno) empleado', false)
            ->join('tbl_empleados e', 'e.id_usuario=tbl_usuarios.id_usuario', 'left')
            ->orderBy('tbl_usuarios.usuario')
            ->findAll();
        return $this->result(true, 'Usuarios consultados.', $rows);
    }

    public function save(?string $id = null): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        if (! is_array($input)) return $this->result(false, 'El cuerpo JSON no es válido.', null, [], 422);
        $input['usuario'] = is_string($input['usuario'] ?? null) ? trim($input['usuario']) : ($input['usuario'] ?? null);
        $validation = service('validation');
        $rules = [
            'usuario' => 'required|string|max_length[50]',
            'tipo_usuario' => 'required|in_list[Administrador,Empleado]',
            'estado' => 'required|in_list[Activo,Inactivo]',
            'contrasena' => ($id === null ? 'required' : 'permit_empty') . '|string|min_length[8]|max_length[255]',
        ];
        if (! $validation->setRules($rules)->run($input)) {
            return $this->result(false, 'Revisa los datos del formulario.', null, $validation->getErrors(), 422);
        }
        $model = new UserModel();
        $existing = $id === null ? null : $model->find((int) $id);
        if ($id !== null && $existing === null) return $this->result(false, 'Usuario no encontrado.', null, [], 404);
        if ($id !== null && (int) $id === (int) session()->get('user')['id_usuario'] && $input['estado'] === 'Inactivo') {
            return $this->result(false, 'No puedes desactivar tu propia cuenta durante la sesión.', null, [], 409);
        }
        $duplicate = (new UserModel())->where('usuario', $input['usuario']);
        if ($id !== null) $duplicate->where('id_usuario !=', (int) $id);
        if ($duplicate->first() !== null) {
            return $this->result(false, 'No se pudo guardar. Verifica que el usuario sea único.', null, [], 409);
        }
        $data = ['usuario' => $input['usuario'], 'tipo_usuario' => $input['tipo_usuario'], 'estado' => $input['estado']];
        if (($input['contrasena'] ?? '') !== '') {
            $data['contrasena'] = password_hash($input['contrasena'], PASSWORD_DEFAULT);
        }
        try {
            if ($id === null) {
                $insertedId = $model->insert($data, true);
                if ($insertedId === false) {
                    log_message('error', 'No se pudo insertar el usuario: {errors}', ['errors' => json_encode($model->errors())]);
                    return $this->result(false, 'No fue posible guardar el usuario.', null, [], 500);
                }
                $id = (string) $insertedId;
            } else {
                if (! $model->update((int) $id, $data)) {
                    log_message('error', 'No se pudo actualizar el usuario: {errors}', ['errors' => json_encode($model->errors())]);
                    return $this->result(false, 'No fue posible guardar el usuario.', null, [], 500);
                }
            }
        } catch (DatabaseException $exception) {
            if ((int) $exception->getCode() !== 1062) throw $exception;
            return $this->result(false, 'No se pudo guardar. Verifica que el usuario sea único.', null, [], 409);
        }
        $saved = (new UserModel())->select('id_usuario, usuario, tipo_usuario, estado')->find((int) $id);
        return $this->result(true, 'Usuario guardado correctamente.', $saved);
    }

    public function status(string $id): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules(['estado' => 'required|in_list[Activo,Inactivo]'])->run($input)) {
            return $this->result(false, 'Estado inválido.', null, $validation->getErrors(), 422);
        }
        $model = new UserModel();
        if ($model->find((int) $id) === null) return $this->result(false, 'Usuario no encontrado.', null, [], 404);
        if ((int) $id === (int) session()->get('user')['id_usuario'] && $input['estado'] === 'Inactivo') {
            return $this->result(false, 'No puedes desactivar tu propia cuenta durante la sesión.', null, [], 409);
        }
        if (! $model->update((int) $id, ['estado' => $input['estado']])) {
            log_message('error', 'No se pudo actualizar el estado del usuario: {errors}', ['errors' => json_encode($model->errors())]);
            return $this->result(false, 'No fue posible actualizar el estado del usuario.', null, [], 500);
        }
        return $this->result(true, 'Estado del usuario actualizado.');
    }

    private function result(bool $success, string $message, mixed $data = null, array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON([
            'success' => $success, 'message' => $message, 'data' => $data, 'errors' => $errors,
        ]);
    }
}
