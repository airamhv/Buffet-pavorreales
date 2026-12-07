<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\SaleModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class Sales extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->result(true, 'Ventas consultadas.', (new SaleModel())->listing());
    }

    public function create(): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules(['id_pedido' => 'required|integer|greater_than[0]'])->run($input)) {
            return $this->result(false, 'Pedido inválido.', null, $validation->getErrors(), 422);
        }
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la venta.');
        try {
            $order = $db->query('SELECT estado FROM tbl_pedidos WHERE id_pedido=? FOR UPDATE', [(int) $input['id_pedido']])->getRowArray();
            if ($order === null) return $this->reject($db, 'El pedido no existe.', 404);
            if ($order['estado'] !== 'Entregado') return $this->reject($db, 'La venta solo puede generarse para pedidos entregados.', 409);
            if ($db->table('tbl_ventas')->where('id_pedido', (int) $input['id_pedido'])->countAllResults()) return $this->reject($db, 'Este pedido ya tiene una venta registrada.', 409);
            $total = $db->query('SELECT COALESCE(SUM(subtotal),0) total FROM tbl_detalle_pedidos WHERE id_pedido=?', [(int) $input['id_pedido']])->getRowArray()['total'];
            $id = (new SaleModel())->insert(['fecha' => date('Y-m-d'), 'hora' => date('H:i:s'), 'total' => $total, 'estado' => 'Pendiente', 'id_pedido' => (int) $input['id_pedido']], true);
            if ($id === false || ! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar la venta.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return $this->result(true, 'Venta generada correctamente.', (new SaleModel())->find($id), [], 201);
    }

    public function action(string $id): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        if (! is_array($input) || ($input['accion'] ?? null) !== 'cancelar') return $this->result(false, 'Acción inválida.', null, [], 422);
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la cancelación.');
        try {
            $sale = $db->query('SELECT estado FROM tbl_ventas WHERE id_venta=? FOR UPDATE', [(int) $id])->getRowArray();
            if ($sale === null) return $this->reject($db, 'Venta no encontrada.', 404);
            if ($sale['estado'] !== 'Pendiente' || $db->table('tbl_pagos')->where(['id_venta' => (int) $id, 'estado' => 'Completado'])->countAllResults()) {
                return $this->reject($db, 'No se puede cancelar una venta cerrada o con pagos activos.', 409);
            }
            $db->table('tbl_ventas')->where('id_venta', (int) $id)->update(['estado' => 'Cancelada']);
            if (! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar la cancelación.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return $this->result(true, 'Venta cancelada.');
    }

    private function reject(BaseConnection $db, string $message, int $status): ResponseInterface
    {
        $db->transRollback();
        return $this->result(false, $message, null, [], $status);
    }

    private function result(bool $success, string $message, mixed $data = null, array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => $success, 'message' => $message, 'data' => $data, 'errors' => $errors]);
    }
}
