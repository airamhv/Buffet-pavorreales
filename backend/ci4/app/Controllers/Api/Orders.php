<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\OrderModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class Orders extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->result(true, 'Pedidos consultados.', (new OrderModel())->listing());
    }

    public function show(string $id): ResponseInterface
    {
        $order = (new OrderModel())->detail((int) $id);
        return $order === null ? $this->result(false, 'Pedido no encontrado.', null, [], 404) : $this->result(true, 'Pedido consultado.', $order);
    }

    public function create(): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules([
            'id_mesa' => 'required|integer|greater_than[0]',
            'id_cliente' => 'permit_empty|integer|greater_than[0]',
            'detalles' => 'required',
        ])->run($input) || ! is_array($input['detalles']) || $input['detalles'] === []) {
            return $this->result(false, 'El pedido debe contener mesa y productos válidos.', null, $validation->getErrors(), 422);
        }
        $items = [];
        foreach ($input['detalles'] as $item) {
            if (! is_array($item) || ! $validation->reset()->setRules([
                'id_producto' => 'required|integer|greater_than[0]',
                'cantidad' => 'required|integer|greater_than[0]|less_than_equal_to[2147483647]',
            ])->run($item)) return $this->result(false, 'Los productos y cantidades deben ser válidos.', null, [], 422);
            $product = (int) $item['id_producto'];
            $items[$product] = ($items[$product] ?? 0) + (int) $item['cantidad'];
            if ($items[$product] > 2147483647) return $this->result(false, 'La cantidad excede el límite permitido.', null, [], 422);
        }
        ksort($items);
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar el pedido.');
        try {
            $clientId = ! empty($input['id_cliente']) ? (int) $input['id_cliente'] : null;
            if ($clientId !== null) {
                $client = $db->query('SELECT estado FROM tbl_clientes WHERE id_cliente=? FOR UPDATE', [$clientId])->getRowArray();
                if ($client === null || $client['estado'] !== 'Activo') return $this->reject($db, 'El cliente no existe o está inactivo.', 422);
            }
            $table = $db->query('SELECT estado FROM tbl_mesas WHERE id_mesa=? FOR UPDATE', [(int) $input['id_mesa']])->getRowArray();
            if ($table === null) return $this->reject($db, 'La mesa indicada no existe.', 422);
            if ($table['estado'] === 'Ocupada') return $this->reject($db, 'La mesa está ocupada.', 409);
            if ($table['estado'] === 'Reservada') return $this->reject($db, 'La mesa está reservada.', 409);
            $active = $db->query('SELECT id_pedido FROM tbl_pedidos WHERE id_mesa=? AND estado NOT IN ("Entregado","Cancelado") LIMIT 1', [(int) $input['id_mesa']])->getRowArray();
            if ($active !== null) return $this->reject($db, 'La mesa ya tiene un pedido activo.', 409);
            $id = (new OrderModel())->insert(['fecha' => date('Y-m-d'), 'hora' => date('H:i:s'), 'estado' => 'Pendiente', 'id_mesa' => (int) $input['id_mesa'], 'id_cliente' => $clientId], true);
            if ($id === false) throw new DatabaseException('No se pudo registrar el pedido.');
            foreach ($items as $productId => $quantity) {
                $product = $db->query('SELECT p.precio,p.disponibilidad,i.cantidad_actual FROM tbl_productos p LEFT JOIN tbl_inventario i ON i.id_producto=p.id_producto WHERE p.id_producto=? FOR UPDATE', [$productId])->getRowArray();
                if ($product === null || $product['disponibilidad'] !== 'Disponible') return $this->reject($db, 'El producto no existe o no está disponible.', 422);
                if ((int) $product['cantidad_actual'] < $quantity) return $this->reject($db, 'No hay existencias suficientes.', 409);
                $price = (float) $product['precio'];
                $db->table('tbl_detalle_pedidos')->insert(['id_pedido' => $id, 'id_producto' => $productId, 'cantidad' => $quantity, 'precio_unitario' => $price, 'subtotal' => round($quantity * $price, 2)]);
            }
            $db->table('tbl_mesas')->where('id_mesa', (int) $input['id_mesa'])->update(['estado' => 'Ocupada']);
            if (! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar el pedido.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return $this->show((string) $id);
    }

    public function action(string $id): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules(['accion' => 'required|in_list[preparar,listo,entregar,cancelar]'])->run($input)) {
            return $this->result(false, 'Acción inválida.', null, $validation->getErrors(), 422);
        }
        $action = $input['accion'];
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la operación del pedido.');
        try {
            $order = $db->query('SELECT * FROM tbl_pedidos WHERE id_pedido=? FOR UPDATE', [(int) $id])->getRowArray();
            if ($order === null) return $this->reject($db, 'Pedido no encontrado.', 404);
            $expected = match ($action) { 'preparar', 'cancelar' => 'Pendiente', 'listo' => 'En preparación', 'entregar' => 'Listo' };
            if ($order['estado'] !== $expected) return $this->reject($db, 'La transición de estado no está permitida.', 409);
            if ($action === 'preparar') {
                $details = $db->table('tbl_detalle_pedidos')->where('id_pedido', (int) $id)->orderBy('id_producto')->get()->getResultArray();
                foreach ($details as $detail) {
                    $stock = $db->query('SELECT cantidad_actual FROM tbl_inventario WHERE id_producto=? FOR UPDATE', [(int) $detail['id_producto']])->getRowArray();
                    if ($stock === null || (int) $stock['cantidad_actual'] < (int) $detail['cantidad']) return $this->reject($db, 'No hay existencias suficientes para preparar el pedido.', 409);
                    $exists = $db->table('tbl_movimientos_inventario')->where(['id_pedido' => (int) $id, 'id_producto' => (int) $detail['id_producto']])->countAllResults();
                    if ($exists) continue;
                    $db->table('tbl_inventario')->where('id_producto', (int) $detail['id_producto'])->update(['cantidad_actual' => (int) $stock['cantidad_actual'] - (int) $detail['cantidad'], 'fecha_actualizacion' => date('Y-m-d H:i:s')]);
                    $db->table('tbl_movimientos_inventario')->insert(['tipo_movimiento' => 'Salida', 'cantidad' => (int) $detail['cantidad'], 'fecha' => date('Y-m-d H:i:s'), 'motivo' => "Preparación del pedido #$id", 'id_producto' => (int) $detail['id_producto'], 'id_pedido' => (int) $id]);
                }
            }
            $state = match ($action) { 'preparar' => 'En preparación', 'listo' => 'Listo', 'entregar' => 'Entregado', 'cancelar' => 'Cancelado' };
            $db->table('tbl_pedidos')->where('id_pedido', (int) $id)->update(['estado' => $state]);
            if ($action === 'entregar' && ! $db->table('tbl_ventas')->where('id_pedido', (int) $id)->countAllResults()) {
                $total = $db->query('SELECT COALESCE(SUM(subtotal),0) total FROM tbl_detalle_pedidos WHERE id_pedido=?', [(int) $id])->getRowArray()['total'];
                $db->table('tbl_ventas')->insert(['fecha' => date('Y-m-d'), 'hora' => date('H:i:s'), 'total' => $total, 'estado' => 'Pendiente', 'id_pedido' => (int) $id]);
            }
            if ($action === 'cancelar') {
                $reservations = $db->table('tbl_reservaciones')->where(['id_mesa' => $order['id_mesa'], 'estado' => 'Confirmada'])->countAllResults();
                $db->table('tbl_mesas')->where('id_mesa', $order['id_mesa'])->update(['estado' => $reservations ? 'Reservada' : 'Disponible']);
            }
            if (! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar la operación del pedido.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return $this->show($id);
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
