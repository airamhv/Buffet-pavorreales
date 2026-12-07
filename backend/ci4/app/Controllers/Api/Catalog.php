<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\CatalogModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class Catalog extends BaseController
{
    private const RULES = [
        'empleados' => [
            'nombre' => 'required|string|max_length[50]', 'apellido_paterno' => 'required|string|max_length[50]',
            'apellido_materno' => 'permit_empty|string|max_length[50]', 'telefono' => 'permit_empty|string|max_length[15]',
            'puesto' => 'required|string|max_length[50]', 'fecha_contratacion' => 'required|valid_date[Y-m-d]',
            'estado' => 'required|in_list[Activo,Inactivo]', 'id_usuario' => 'permit_empty|integer|greater_than[0]',
        ],
        'clientes' => [
            'nombre' => 'required|string|max_length[50]', 'apellido_paterno' => 'required|string|max_length[50]',
            'apellido_materno' => 'permit_empty|string|max_length[50]', 'telefono' => 'required|string|max_length[15]',
            'correo' => 'permit_empty|valid_email|max_length[100]',
        ],
        'mesas' => ['numero_mesa' => 'required|integer|greater_than[0]', 'capacidad' => 'required|integer|greater_than[0]', 'estado' => 'required|in_list[Disponible,Ocupada,Reservada]'],
        'categorias' => ['nombre_categoria' => 'required|string|max_length[50]', 'descripcion' => 'permit_empty|string|max_length[150]', 'estado' => 'required|in_list[Activo,Inactivo]'],
        'productos' => ['nombre_producto' => 'required|string|max_length[100]', 'descripcion' => 'permit_empty|string|max_length[200]', 'precio' => 'required|decimal|greater_than[0]', 'disponibilidad' => 'required|in_list[Disponible,No disponible]', 'id_categoria' => 'required|integer|greater_than[0]'],
        'proveedores' => ['nombre_proveedor' => 'required|string|max_length[100]', 'telefono' => 'required|string|max_length[15]', 'correo' => 'permit_empty|valid_email|max_length[100]', 'direccion' => 'permit_empty|string|max_length[200]', 'estado' => 'required|in_list[Activo,Inactivo]'],
    ];

    public function index(string $resource): ResponseInterface
    {
        return $this->result(true, 'Registros consultados.', (new CatalogModel($resource))->rows($resource));
    }

    public function save(string $resource, ?string $id = null): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        if (! is_array($input)) return $this->result(false, 'El cuerpo JSON no es válido.', null, [], 422);
        $rules = self::RULES[$resource];
        $data = [];
        foreach ($rules as $field => $rule) {
            $value = $input[$field] ?? null;
            $data[$field] = is_string($value) ? trim($value) : $value;
            if ($data[$field] === '' && str_starts_with($rule, 'permit_empty')) $data[$field] = null;
        }
        $validation = service('validation');
        if (! $validation->setRules($rules)->run($data)) {
            return $this->result(false, 'Revisa los datos del formulario.', null, $validation->getErrors(), 422);
        }
        $model = new CatalogModel($resource);
        if ($id !== null && $model->find((int) $id) === null) return $this->result(false, 'Registro no encontrado.', null, [], 404);
        $db = db_connect();
        if ($resource === 'productos' && ! $db->table('tbl_categorias')->where('id_categoria', $data['id_categoria'])->countAllResults()) {
            return $this->result(false, 'La categoría indicada no existe.', null, [], 422);
        }
        if ($resource === 'empleados' && $data['id_usuario'] !== null && ! $db->table('tbl_usuarios')->where('id_usuario', $data['id_usuario'])->countAllResults()) {
            return $this->result(false, 'La cuenta indicada no existe.', null, [], 422);
        }
        $unique = match ($resource) {
            'mesas' => 'numero_mesa', 'categorias' => 'nombre_categoria',
            'empleados' => 'id_usuario', 'clientes' => 'correo', default => null,
        };
        if ($unique !== null && $data[$unique] !== null) {
            $candidate = (new CatalogModel($resource))->where($unique, $data[$unique]);
            if ($id !== null) {
                $keys = ['mesas' => 'id_mesa', 'categorias' => 'id_categoria', 'empleados' => 'id_empleado', 'clientes' => 'id_cliente'];
                $candidate->where($keys[$resource] . ' !=', (int) $id);
            }
            if ($candidate->first() !== null) return $this->result(false, 'Ya existe un registro con ese dato.', null, [$unique => 'Dato duplicado.'], 409);
        }
        if ($resource === 'clientes' && $id === null) $data['estado'] = 'Activo';
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la transacción.');
        try {
            if ($id === null) {
                $inserted = $model->insert($data, true);
                if ($inserted === false) throw new DatabaseException('No se pudo insertar el registro.');
                $id = (string) $inserted;
                if ($resource === 'productos') {
                    $db->table('tbl_inventario')->insert(['cantidad_actual' => 0, 'stock_minimo' => 0, 'fecha_actualizacion' => date('Y-m-d H:i:s'), 'id_producto' => (int) $id]);
                }
            } elseif (! $model->update((int) $id, $data)) {
                throw new DatabaseException('No se pudo actualizar el registro.');
            }
            if ($db->transStatus() === false) throw new DatabaseException('No se pudo completar la transacción.');
            if (! $db->transCommit()) throw new DatabaseException('No se pudo confirmar la transacción.');
        } catch (Throwable $exception) {
            $db->transRollback();
            if ($exception instanceof DatabaseException && in_array((int) $exception->getCode(), [1062, 1452], true)) return $this->result(false, 'Dato duplicado o relación inválida.', null, [], 409);
            throw $exception;
        }
        return $this->result(true, 'Registro guardado.', (new CatalogModel($resource))->find((int) $id));
    }

    public function status(string $resource, string $id): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $field = $resource === 'productos' ? 'disponibilidad' : 'estado';
        $values = $resource === 'productos' ? 'Disponible,No disponible' : ($resource === 'mesas' ? 'Disponible,Ocupada,Reservada' : 'Activo,Inactivo');
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules([$field => "required|in_list[$values]"])->run($input)) {
            return $this->result(false, 'Estado inválido.', null, $validation->getErrors(), 422);
        }
        $model = new CatalogModel($resource);
        if ($model->find((int) $id) === null) return $this->result(false, 'Registro no encontrado.', null, [], 404);
        if (! $model->update((int) $id, [$field => $input[$field]])) {
            log_message('error', 'No se pudo actualizar el estado de {resource} #{id}', ['resource' => $resource, 'id' => $id]);
            return $this->result(false, 'No fue posible actualizar el estado.', null, [], 500);
        }
        return $this->result(true, 'Estado actualizado.');
    }

    private function result(bool $success, string $message, mixed $data = null, array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => $success, 'message' => $message, 'data' => $data, 'errors' => $errors]);
    }
}
