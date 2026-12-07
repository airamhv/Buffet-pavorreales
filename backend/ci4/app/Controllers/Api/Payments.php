<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\PaymentModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class Payments extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->result(true, 'Pagos consultados.', (new PaymentModel())->listing());
    }

    public function create(): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules([
            'id_venta' => 'required|integer|greater_than[0]',
            'monto' => 'required|decimal|greater_than[0]|less_than_equal_to[99999999.99]',
            'metodo_pago' => 'required|in_list[Efectivo,Tarjeta,Transferencia]',
            'monto_recibido' => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[99999999.99]',
        ])->run($input)) return $this->result(false, 'Revisa los datos del pago.', null, $validation->getErrors(), 422);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', (string) $input['monto'])
            || (isset($input['monto_recibido']) && $input['monto_recibido'] !== '' && ! preg_match('/^\d+(?:\.\d{1,2})?$/', (string) $input['monto_recibido']))) {
            return $this->result(false, 'Los importes deben tener como máximo dos decimales.', null, [], 422);
        }
        $amount = (int) round((float) $input['monto'] * 100);
        $receivedInput = $input['monto_recibido'] ?? '';
        $received = (int) round((float) ($receivedInput === '' ? $input['monto'] : $receivedInput) * 100);
        if ($received < $amount) return $this->result(false, 'El monto recibido no puede ser menor al pago.', null, [], 422);
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar el pago.');
        try {
            $sale = $db->query('SELECT * FROM tbl_ventas WHERE id_venta=? FOR UPDATE', [(int) $input['id_venta']])->getRowArray();
            if ($sale === null || $sale['estado'] === 'Cancelada') return $this->reject($db, 'La venta no existe o está cancelada.', 409);
            $paid = $db->query('SELECT COALESCE(SUM(monto),0) total FROM tbl_pagos WHERE id_venta=? AND estado="Completado"', [(int) $input['id_venta']])->getRowArray()['total'];
            $balance = (int) round(((float) $sale['total'] - (float) $paid) * 100);
            if ($amount > $balance) return $this->reject($db, 'El pago supera el saldo pendiente.', 409);
            $paymentId = (new PaymentModel())->insert(['fecha' => date('Y-m-d'), 'hora' => date('H:i:s'), 'monto' => $amount / 100, 'metodo_pago' => $input['metodo_pago'], 'estado' => 'Completado', 'id_venta' => (int) $input['id_venta']], true);
            if ($paymentId === false) throw new DatabaseException('No se pudo registrar el pago.');
            $balance -= $amount;
            if ($balance === 0) {
                $db->table('tbl_ventas')->where('id_venta', (int) $input['id_venta'])->update(['estado' => 'Pagada']);
                $db->query('UPDATE tbl_mesas m JOIN tbl_pedidos p ON p.id_mesa=m.id_mesa SET m.estado=IF(EXISTS(SELECT 1 FROM tbl_reservaciones r WHERE r.id_mesa=m.id_mesa AND r.estado="Confirmada"),"Reservada","Disponible") WHERE p.id_pedido=? AND NOT EXISTS(SELECT 1 FROM tbl_pedidos p2 WHERE p2.id_mesa=m.id_mesa AND p2.id_pedido<>p.id_pedido AND p2.estado NOT IN ("Entregado","Cancelado"))', [(int) $sale['id_pedido']]);
            }
            if (! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar el pago.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return $this->result(true, 'Pago registrado correctamente.', ['id_pago' => $paymentId, 'saldo' => $balance / 100, 'cambio' => $input['metodo_pago'] === 'Efectivo' ? ($received - $amount) / 100 : 0], [], 201);
    }

    public function action(string $id): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules(['accion' => 'required|in_list[cancelar,cambiar_metodo]'])->run($input)) return $this->result(false, 'Acción inválida.', null, $validation->getErrors(), 422);
        if ($input['accion'] === 'cambiar_metodo' && ! $validation->reset()->setRules(['metodo_pago' => 'required|in_list[Efectivo,Tarjeta,Transferencia]'])->run($input)) return $this->result(false, 'Método de pago inválido.', null, $validation->getErrors(), 422);
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la operación del pago.');
        try {
            $initial = $db->table('tbl_pagos')->select('id_venta')->where('id_pago', (int) $id)->get()->getRowArray();
            if ($initial === null) return $this->reject($db, 'Pago no encontrado.', 404);
            $sale = $db->query('SELECT * FROM tbl_ventas WHERE id_venta=? FOR UPDATE', [(int) $initial['id_venta']])->getRowArray();
            $payment = $db->query('SELECT * FROM tbl_pagos WHERE id_pago=? FOR UPDATE', [(int) $id])->getRowArray();
            if ($sale === null || $sale['estado'] === 'Cancelada' || $payment === null || $payment['estado'] !== 'Completado') return $this->reject($db, 'El pago no está disponible para esta operación.', 409);
            if ($input['accion'] === 'cambiar_metodo') {
                $db->table('tbl_pagos')->where('id_pago', (int) $id)->update(['metodo_pago' => $input['metodo_pago']]);
            } else {
                $db->table('tbl_pagos')->where('id_pago', (int) $id)->update(['estado' => 'Cancelado']);
                $paid = $db->query('SELECT COALESCE(SUM(monto),0) total FROM tbl_pagos WHERE id_venta=? AND estado="Completado"', [(int) $sale['id_venta']])->getRowArray()['total'];
                $db->table('tbl_ventas')->where('id_venta', $sale['id_venta'])->update(['estado' => (float) $paid >= (float) $sale['total'] ? 'Pagada' : 'Pendiente']);
            }
            if (! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar la operación del pago.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return $this->result(true, $input['accion'] === 'cancelar' ? 'Pago cancelado y saldo recalculado.' : 'Método de pago actualizado.');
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
