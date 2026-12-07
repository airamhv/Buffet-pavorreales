<?php

declare(strict_types=1);

final class ReservationController extends BaseModel
{
    public static function index(): void
    {
        AuthMiddleware::user();
        $rows = self::db()->query(
            'SELECT r.*, CONCAT_WS(" ", c.nombre, c.apellido_paterno, c.apellido_materno) cliente, c.telefono, c.correo, m.numero_mesa, m.capacidad, m.estado estado_mesa
             FROM tbl_reservaciones r JOIN tbl_clientes c ON c.id_cliente=r.id_cliente
             JOIN tbl_mesas m ON m.id_mesa=r.id_mesa ORDER BY r.fecha DESC, r.hora DESC'
        )->fetchAll();
        JsonResponse::send(true, 'Reservaciones consultadas.', $rows);
    }

    public static function save(?int $id = null): void
    {
        AuthMiddleware::user();
        $input = Request::json();
        $data = self::validated($input);
        self::validateAvailability($data, $id);
        $columns = array_keys($data);
        $params = array_combine(array_map(fn($column) => ":$column", $columns), array_values($data));
        $db = self::db();
        $db->beginTransaction();
        try {
            if ($id === null) {
                $sql = sprintf('INSERT INTO tbl_reservaciones (%s) VALUES (%s)', implode(',', $columns), implode(',', array_keys($params)));
                $db->prepare($sql)->execute($params);
                $id = (int)$db->lastInsertId();
            } else {
                $current = self::find('tbl_reservaciones', 'id_reservacion', $id);
                if (in_array($current['estado'], ['Cancelada', 'Finalizada'], true)) {
                    JsonResponse::error('No se puede editar una reservación cerrada.', 409);
                }
                $assignments = implode(',', array_map(fn($column) => "$column=:$column", $columns));
                $db->prepare("UPDATE tbl_reservaciones SET $assignments WHERE id_reservacion=:id")->execute($params + ['id' => $id]);
            }
            if ($data['estado'] === 'Confirmada') {
                $db->prepare('UPDATE tbl_mesas SET estado="Reservada" WHERE id_mesa=:id AND estado<>"Ocupada"')
                    ->execute(['id' => $data['id_mesa']]);
            }
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        JsonResponse::send(true, 'Reservación guardada correctamente.', self::find('tbl_reservaciones', 'id_reservacion', $id));
    }

    public static function action(int $id): void
    {
        AuthMiddleware::user();
        $input = Request::json();
        $action = Request::enum($input, 'accion', ['confirmar', 'cancelar', 'finalizar']);
        $reservation = self::find('tbl_reservaciones', 'id_reservacion', $id);
        $state = match ($action) {
            'confirmar' => 'Confirmada',
            'cancelar' => 'Cancelada',
            'finalizar' => 'Finalizada',
        };
        if (in_array($reservation['estado'], ['Cancelada', 'Finalizada'], true)) {
            JsonResponse::error('La reservación ya está cerrada.', 409);
        }
        $db = self::db();
        $db->beginTransaction();
        try {
            if ($action === 'confirmar') {
                self::validateAvailability($reservation, $id);
                $db->prepare('UPDATE tbl_mesas SET estado="Reservada" WHERE id_mesa=:id AND estado <> "Ocupada"')
                    ->execute(['id' => $reservation['id_mesa']]);
                $db->prepare('UPDATE tbl_reservaciones SET estado=:state WHERE id_reservacion=:id')->execute(['state' => $state, 'id' => $id]);
            } else {
                $db->prepare('UPDATE tbl_reservaciones SET estado=:state WHERE id_reservacion=:id')->execute(['state' => $state, 'id' => $id]);
                if (!self::tableHasActiveOrder((int)$reservation['id_mesa'])) {
                    $db->prepare('UPDATE tbl_mesas SET estado="Disponible" WHERE id_mesa=:id AND estado="Reservada"')->execute(['id' => $reservation['id_mesa']]);
                }
            }
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        JsonResponse::send(true, "Reservación {$state}.", self::find('tbl_reservaciones', 'id_reservacion', $id));
    }

    private static function validated(array $input): array
    {
        $client = Request::integer($input, 'id_cliente');
        $table = Request::integer($input, 'id_mesa');
        $clientExists = self::db()->prepare('SELECT 1 FROM tbl_clientes WHERE id_cliente=:id');
        $clientExists->execute(['id' => $client]);
        $tableStatement = self::db()->prepare('SELECT capacidad FROM tbl_mesas WHERE id_mesa=:id');
        $tableStatement->execute(['id' => $table]);
        $capacity = $tableStatement->fetchColumn();
        if (!$clientExists->fetchColumn()) {
            JsonResponse::error('El cliente indicado no existe.', 422);
        }
        if ($capacity === false) {
            JsonResponse::error('La mesa indicada no existe.', 422);
        }
        $people = Request::integer($input, 'cantidad_personas');
        if ($people > (int)$capacity) {
            JsonResponse::error('La cantidad de personas supera la capacidad de la mesa.', 422);
        }
        return [
            'fecha' => Request::date($input, 'fecha'),
            'hora' => Request::time($input, 'hora'),
            'cantidad_personas' => $people,
            'estado' => Request::enum($input, 'estado', ['Pendiente', 'Confirmada', 'Cancelada', 'Finalizada']),
            'id_cliente' => $client,
            'id_mesa' => $table,
        ];
    }

    private static function validateAvailability(array $data, ?int $excludeId): void
    {
        if (($data['estado'] ?? '') === 'Confirmada') {
            $start = new DateTimeImmutable($data['fecha'] . ' ' . substr($data['hora'], 0, 8));
            $end = $start->modify('+' . RESERVATION_DURATION_MINUTES . ' minutes');
            $statement = self::db()->prepare(
                'SELECT fecha, hora FROM tbl_reservaciones WHERE id_mesa=:table AND estado="Confirmada" AND fecha=:date AND (:excluded=0 OR id_reservacion<>:excluded_id)'
            );
            $excluded = $excludeId ?? 0;
            $statement->execute(['table' => $data['id_mesa'], 'date' => $data['fecha'], 'excluded' => $excluded, 'excluded_id' => $excluded]);
            foreach ($statement->fetchAll() as $row) {
                $otherStart = new DateTimeImmutable($row['fecha'] . ' ' . $row['hora']);
                $otherEnd = $otherStart->modify('+' . RESERVATION_DURATION_MINUTES . ' minutes');
                if ($start < $otherEnd && $end > $otherStart) {
                    JsonResponse::error('La mesa ya tiene una reservación confirmada en ese horario.', 409);
                }
            }
        }
    }

    private static function tableHasActiveOrder(int $tableId): bool
    {
        $statement = self::db()->prepare('SELECT 1 FROM tbl_pedidos WHERE id_mesa=:id AND estado NOT IN ("Entregado", "Cancelado") LIMIT 1');
        $statement->execute(['id' => $tableId]);
        return (bool)$statement->fetchColumn();
    }
}
