<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\ReservationModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use Throwable;

final class Reservations extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->result(true, 'Reservaciones consultadas.', (new ReservationModel())->listing());
    }

    public function save(?string $id = null): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        $rules = [
            'id_cliente' => 'required|integer|greater_than[0]',
            'id_mesa' => 'required|integer|greater_than[0]',
            'fecha' => 'required|valid_date[Y-m-d]',
            'hora' => 'required|regex_match[/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/]',
            'cantidad_personas' => 'required|integer|greater_than[0]',
            'estado' => 'required|in_list[Pendiente,Confirmada,Cancelada,Finalizada]',
        ];
        if (! is_array($input) || ! $validation->setRules($rules)->run($input)) {
            return $this->result(false, 'Revisa los datos de la reservación.', null, $validation->getErrors(), 422);
        }
        $data = array_intersect_key($input, $rules);
        $when = new DateTimeImmutable($data['fecha'] . ' ' . $data['hora']);
        if ($when < new DateTimeImmutable()) {
            return $this->result(false, 'La fecha y hora de la reservación deben ser futuras.', null, [], 422);
        }
        return $this->change($id === null ? null : (int) $id, $data);
    }

    public function action(string $id): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $validation = service('validation');
        if (! is_array($input) || ! $validation->setRules(['accion' => 'required|in_list[confirmar,cancelar,finalizar]'])->run($input)) {
            return $this->result(false, 'Acción inválida.', null, $validation->getErrors(), 422);
        }
        return $this->change((int) $id, null, $input['accion']);
    }

    private function change(?int $id, ?array $data, ?string $action = null): ResponseInterface
    {
        $db = db_connect();
        if (! $db->transBegin()) throw new DatabaseException('No se pudo iniciar la transacción de reservación.');
        try {
            $current = $id === null ? null : $db->query('SELECT * FROM tbl_reservaciones WHERE id_reservacion=? FOR UPDATE', [$id])->getRowArray();
            if ($id !== null && $current === null) return $this->reject($db, 'Reservación no encontrada.', 404);
            if ($current !== null && in_array($current['estado'], ['Cancelada', 'Finalizada'], true)) {
                return $this->reject($db, 'No se puede modificar una reservación cerrada.', 409);
            }
            if ($action !== null) {
                $data = $current;
                $data['estado'] = match ($action) { 'confirmar' => 'Confirmada', 'cancelar' => 'Cancelada', 'finalizar' => 'Finalizada' };
                unset($data['id_reservacion']);
            }
            $client = $db->query('SELECT estado FROM tbl_clientes WHERE id_cliente=? FOR UPDATE', [(int) $data['id_cliente']])->getRowArray();
            if ($client === null) return $this->reject($db, 'El cliente indicado no existe.', 422);
            if ($client['estado'] !== 'Activo' && ($current === null || (int) $current['id_cliente'] !== (int) $data['id_cliente'])) {
                return $this->reject($db, 'El cliente está inactivo y no puede seleccionarse.', 409);
            }
            $tables = array_unique(array_map('intval', array_filter([$current['id_mesa'] ?? null, $data['id_mesa']])));
            sort($tables);
            $selected = null;
            foreach ($tables as $tableId) {
                $table = $db->query('SELECT * FROM tbl_mesas WHERE id_mesa=? FOR UPDATE', [$tableId])->getRowArray();
                if ($tableId === (int) $data['id_mesa']) $selected = $table;
            }
            if ($selected === null) return $this->reject($db, 'La mesa indicada no existe.', 422);
            if ((int) $data['cantidad_personas'] > (int) $selected['capacidad']) {
                return $this->reject($db, 'La mesa no tiene capacidad suficiente.', 422);
            }
            if ($data['estado'] === 'Confirmada') {
                if ($selected['estado'] === 'Ocupada') return $this->reject($db, 'La mesa está ocupada.', 409);
                $start = (new DateTimeImmutable($data['fecha'] . ' ' . $data['hora']))->format('Y-m-d H:i:s');
                $end = (new DateTimeImmutable($start))->modify('+120 minutes')->format('Y-m-d H:i:s');
                $overlap = $db->query('SELECT id_reservacion FROM tbl_reservaciones WHERE id_mesa=? AND estado="Confirmada" AND id_reservacion<>? AND TIMESTAMP(fecha,hora)<? AND DATE_ADD(TIMESTAMP(fecha,hora), INTERVAL 120 MINUTE)>? LIMIT 1', [(int) $data['id_mesa'], $id ?? 0, $end, $start])->getRowArray();
                if ($overlap !== null) return $this->reject($db, 'La mesa ya está reservada en ese horario.', 409);
            }
            $model = new ReservationModel();
            if ($id === null) {
                $id = $model->insert($data, true);
                if ($id === false) throw new DatabaseException('No se pudo registrar la reservación.');
            } elseif (! $model->update($id, $data)) {
                throw new DatabaseException('No se pudo actualizar la reservación.');
            }
            if ($data['estado'] === 'Confirmada') {
                $db->table('tbl_mesas')->where('id_mesa', (int) $data['id_mesa'])->update(['estado' => 'Reservada']);
            }
            if ($current !== null && $current['estado'] === 'Confirmada'
                && ($data['estado'] !== 'Confirmada' || (int) $current['id_mesa'] !== (int) $data['id_mesa'])) {
                $this->releaseTable($db, (int) $current['id_mesa']);
            }
            if (! $db->transStatus() || ! $db->transCommit()) throw new DatabaseException('No se pudo confirmar la reservación.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return $this->result(true, 'Reservación guardada correctamente.', (new ReservationModel())->find($id));
    }

    private function releaseTable(BaseConnection $db, int $tableId): void
    {
        $reservation = $db->table('tbl_reservaciones')->where('id_mesa', $tableId)->where('estado', 'Confirmada')->countAllResults();
        $order = $db->table('tbl_pedidos')->where('id_mesa', $tableId)->whereNotIn('estado', ['Entregado', 'Cancelado'])->countAllResults();
        if (! $reservation && ! $order) $db->table('tbl_mesas')->where('id_mesa', $tableId)->where('estado', 'Reservada')->update(['estado' => 'Disponible']);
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
