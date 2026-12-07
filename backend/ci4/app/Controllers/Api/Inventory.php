<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\InventoryModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class Inventory extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->result(true, 'Inventario consultado.', (new InventoryModel())->listing());
    }

    public function movements(): ResponseInterface
    {
        return $this->result(true, 'Movimientos consultados.', (new InventoryModel())->movements());
    }

    public function configure(): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules([
            'id_producto' => 'required|integer|greater_than[0]',
            'stock_minimo' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[2147483647]',
        ])->run($input)) {
            return $this->result(false, 'Revisa los datos del formulario.', null, $validation->getErrors(), 422);
        }
        $model = new InventoryModel();
        $inventory = $model->where('id_producto', (int) $input['id_producto'])->first();
        if ($inventory === null) return $this->result(false, 'El producto no tiene inventario inicial.', null, [], 404);
        if (! $model->update($inventory['id_inventario'], ['stock_minimo' => (int) $input['stock_minimo'], 'fecha_actualizacion' => date('Y-m-d H:i:s')])) {
            log_message('error', 'No se pudo actualizar el stock mínimo para producto {id}', ['id' => $input['id_producto']]);
            return $this->result(false, 'No fue posible actualizar el stock mínimo.', null, [], 500);
        }
        return $this->result(true, 'Stock mínimo actualizado.');
    }

    public function createMovement(): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        if (is_array($input) && is_string($input['motivo'] ?? null)) $input['motivo'] = trim($input['motivo']);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules([
            'id_producto' => 'required|integer|greater_than[0]',
            'tipo_movimiento' => 'required|in_list[Entrada,Salida]',
            'cantidad' => 'required|integer|greater_than[0]|less_than_equal_to[2147483647]',
            'motivo' => 'required|string|max_length[150]',
        ])->run($input)) {
            return $this->result(false, 'Revisa los datos del formulario.', null, $validation->getErrors(), 422);
        }
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la transacción de inventario.');
        try {
            $stock = $db->query('SELECT cantidad_actual FROM tbl_inventario WHERE id_producto = ? FOR UPDATE', [(int) $input['id_producto']])->getRowArray();
            if ($stock === null) {
                $db->transRollback();
                return $this->result(false, 'El producto no tiene inventario inicial.', null, [], 404);
            }
            $current = (int) $stock['cantidad_actual'];
            $quantity = (int) $input['cantidad'];
            $updated = $input['tipo_movimiento'] === 'Entrada' ? $current + $quantity : $current - $quantity;
            if ($updated < 0 || $updated > 2147483647) {
                $db->transRollback();
                return $this->result(false, $updated < 0 ? 'La salida dejaría existencias negativas.' : 'La entrada excede el límite de existencias.', null, [], 409);
            }
            $db->table('tbl_inventario')->where('id_producto', (int) $input['id_producto'])->update([
                'cantidad_actual' => $updated, 'fecha_actualizacion' => date('Y-m-d H:i:s'),
            ]);
            $db->table('tbl_movimientos_inventario')->insert([
                'tipo_movimiento' => $input['tipo_movimiento'], 'cantidad' => $quantity,
                'fecha' => date('Y-m-d H:i:s'), 'motivo' => $input['motivo'], 'id_producto' => (int) $input['id_producto'],
            ]);
            if (! $db->transStatus()) throw new DatabaseException('No se pudo completar el movimiento.');
            if (! $db->transCommit()) throw new DatabaseException('No se pudo confirmar el movimiento.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return $this->result(true, 'Movimiento registrado y existencias actualizadas.', null, [], 201);
    }

    private function result(bool $success, string $message, mixed $data = null, array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => $success, 'message' => $message, 'data' => $data, 'errors' => $errors]);
    }
}
