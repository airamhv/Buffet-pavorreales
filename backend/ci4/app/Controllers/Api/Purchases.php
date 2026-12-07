<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\PurchaseModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class Purchases extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->result(true, 'Compras consultadas.', (new PurchaseModel())->listing());
    }

    public function show(string $id): ResponseInterface
    {
        $purchase = (new PurchaseModel())->detail((int) $id);
        return $purchase === null ? $this->result(false, 'Compra no encontrada.', null, [], 404) : $this->result(true, 'Compra consultada.', $purchase);
    }

    public function create(): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules(['id_proveedor' => 'required|integer|greater_than[0]', 'fecha' => 'required|valid_date[Y-m-d]', 'detalles' => 'required'])->run($input) || ! is_array($input['detalles']) || $input['detalles'] === []) {
            return $this->result(false, 'Revisa los datos de la compra.', null, $validation->getErrors(), 422);
        }
        $items = [];
        $total = 0;
        foreach ($input['detalles'] as $item) {
            if (! is_array($item) || ! $validation->reset()->setRules([
                'id_producto' => 'required|integer|greater_than[0]', 'cantidad' => 'required|integer|greater_than[0]|less_than_equal_to[2147483647]',
                'costo_unitario' => 'required|decimal|greater_than[0]|less_than_equal_to[99999999.99]',
            ])->run($item) || ! preg_match('/^\d+(?:\.\d{1,2})?$/', (string) $item['costo_unitario'])) {
                return $this->result(false, 'Productos, cantidades y costos deben ser válidos.', null, [], 422);
            }
            $quantity = (int) $item['cantidad'];
            $cost = (int) round((float) $item['costo_unitario'] * 100);
            if ($cost > intdiv(9999999999 - $total, $quantity)) return $this->result(false, 'El total excede el límite permitido.', null, [], 422);
            $subtotal = $cost * $quantity;
            $total += $subtotal;
            $items[] = ['id_producto' => (int) $item['id_producto'], 'cantidad' => $quantity, 'costo_unitario' => $cost / 100, 'subtotal' => $subtotal / 100];
        }
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la compra.');
        try {
            $provider = $db->query('SELECT estado FROM tbl_proveedores WHERE id_proveedor=? FOR UPDATE', [(int) $input['id_proveedor']])->getRowArray();
            if ($provider === null || $provider['estado'] !== 'Activo') return $this->reject($db, 'El proveedor debe existir y estar activo.', 422);
            $id = (new PurchaseModel())->insert(['fecha' => $input['fecha'], 'total' => $total / 100, 'estado' => 'Pendiente', 'id_proveedor' => (int) $input['id_proveedor']], true);
            if ($id === false) throw new DatabaseException('No se pudo registrar la compra.');
            foreach ($items as $item) {
                if (! $db->table('tbl_productos')->where('id_producto', $item['id_producto'])->countAllResults()) return $this->reject($db, 'Un producto de la compra no existe.', 422);
                $db->table('tbl_detalle_compras')->insert(['id_compra' => $id] + $item);
            }
            if (! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar la compra.');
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
        if (! is_array($input) || ! $validation->setRules(['accion' => 'required|in_list[completar,cancelar]'])->run($input)) return $this->result(false, 'Acción inválida.', null, $validation->getErrors(), 422);
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la operación de compra.');
        try {
            $purchase = $db->query('SELECT estado FROM tbl_compras WHERE id_compra=? FOR UPDATE', [(int) $id])->getRowArray();
            if ($purchase === null || $purchase['estado'] !== 'Pendiente') return $this->reject($db, 'La compra no está disponible para esta operación.', 409);
            if ($input['accion'] === 'completar') {
                $details = $db->query('SELECT id_producto,SUM(cantidad) cantidad FROM tbl_detalle_compras WHERE id_compra=? GROUP BY id_producto ORDER BY id_producto', [(int) $id])->getResultArray();
                foreach ($details as $detail) {
                    $productId = (int) $detail['id_producto'];
                    $quantity = (int) $detail['cantidad'];
                    $inventory = $db->query('SELECT cantidad_actual FROM tbl_inventario WHERE id_producto=? FOR UPDATE', [$productId])->getRowArray();
                    if ($db->table('tbl_movimientos_inventario')->where(['id_compra' => (int) $id, 'id_producto' => $productId])->countAllResults()) continue;
                    $stock = $inventory === null ? 0 : (int) $inventory['cantidad_actual'];
                    if ($quantity > 2147483647 - $stock) return $this->reject($db, 'La compra excede el límite de existencias.', 409);
                    if ($inventory === null) {
                        $db->table('tbl_inventario')->insert(['id_producto' => $productId, 'cantidad_actual' => $quantity, 'stock_minimo' => 0, 'fecha_actualizacion' => date('Y-m-d H:i:s')]);
                    } else {
                        $db->table('tbl_inventario')->where('id_producto', $productId)->update(['cantidad_actual' => $stock + $quantity, 'fecha_actualizacion' => date('Y-m-d H:i:s')]);
                    }
                    $db->table('tbl_movimientos_inventario')->insert(['tipo_movimiento' => 'Entrada', 'cantidad' => $quantity, 'fecha' => date('Y-m-d H:i:s'), 'motivo' => "Compra #$id completada", 'id_producto' => $productId, 'id_compra' => (int) $id]);
                }
            }
            $db->table('tbl_compras')->where('id_compra', (int) $id)->update(['estado' => $input['accion'] === 'completar' ? 'Completada' : 'Cancelada']);
            if (! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar la operación de compra.');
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
