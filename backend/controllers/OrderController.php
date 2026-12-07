<?php

declare(strict_types=1);

final class OrderController extends BaseModel
{
    public static function index(): void
    {
        AuthMiddleware::user();
        $rows = self::db()->query(
            'SELECT p.*, m.numero_mesa, CONCAT_WS(" ", c.nombre, c.apellido_paterno, c.apellido_materno) cliente,
                    v.id_venta, COALESCE(SUM(d.subtotal),0) total
             FROM tbl_pedidos p JOIN tbl_mesas m ON m.id_mesa=p.id_mesa
             LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente
             LEFT JOIN tbl_ventas v ON v.id_pedido=p.id_pedido
             LEFT JOIN tbl_detalle_pedidos d ON d.id_pedido=p.id_pedido
             GROUP BY p.id_pedido ORDER BY p.fecha DESC, p.hora DESC'
        )->fetchAll();
        JsonResponse::send(true, 'Pedidos consultados.', $rows);
    }

    public static function show(int $id): void
    {
        AuthMiddleware::user();
        $order = self::db()->prepare(
            'SELECT p.*, m.numero_mesa, CONCAT_WS(" ", c.nombre, c.apellido_paterno) cliente
             FROM tbl_pedidos p JOIN tbl_mesas m ON m.id_mesa=p.id_mesa LEFT JOIN tbl_clientes c ON c.id_cliente=p.id_cliente WHERE p.id_pedido=:id'
        );
        $order->execute(['id' => $id]);
        $data = $order->fetch();
        if (!$data) {
            JsonResponse::error('Pedido no encontrado.', 404);
        }
        $details = self::db()->prepare(
            'SELECT d.*, p.nombre_producto FROM tbl_detalle_pedidos d JOIN tbl_productos p ON p.id_producto=d.id_producto WHERE d.id_pedido=:id'
        );
        $details->execute(['id' => $id]);
        $data['detalles'] = $details->fetchAll();
        $data['total'] = array_sum(array_map(fn($detail) => (float)$detail['subtotal'], $data['detalles']));
        JsonResponse::send(true, 'Pedido consultado.', $data);
    }

    public static function create(): void
    {
        AuthMiddleware::user();
        $input = Request::json();
        $table = self::table(Request::integer($input, 'id_mesa'));
        $client = $input['id_cliente'] ?? null;
        if ($client !== null && $client !== '') {
            $client = Request::integer($input, 'id_cliente');
            self::ensureExists('tbl_clientes', 'id_cliente', $client);
        } else {
            $client = null;
        }
        $items = $input['detalles'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            JsonResponse::error('El pedido debe contener al menos un producto.', 422);
        }
        $items = self::groupItems($items);
        $db = self::db();
        $db->beginTransaction();
        try {
            $tableLock = $db->prepare('SELECT estado FROM tbl_mesas WHERE id_mesa=:id FOR UPDATE');
            $tableLock->execute(['id' => $table['id_mesa']]);
            $active = $db->prepare('SELECT 1 FROM tbl_pedidos WHERE id_mesa=:id AND estado NOT IN ("Entregado","Cancelado") LIMIT 1');
            $active->execute(['id' => $table['id_mesa']]);
            if ($active->fetchColumn()) {
                JsonResponse::error('La mesa ya tiene un pedido activo.', 409);
            }
            $db->prepare('INSERT INTO tbl_pedidos (fecha,hora,estado,id_mesa,id_cliente) VALUES (CURDATE(),CURTIME(),"Pendiente",:table,:client)')
                ->execute(['table' => $table['id_mesa'], 'client' => $client]);
            $orderId = (int)$db->lastInsertId();
            foreach ($items as $item) {
                $productId = Request::integer($item, 'id_producto');
                $quantity = Request::integer($item, 'cantidad');
                $product = $db->prepare('SELECT p.precio,p.disponibilidad,COALESCE(i.cantidad_actual,0) stock FROM tbl_productos p LEFT JOIN tbl_inventario i ON i.id_producto=p.id_producto WHERE p.id_producto=:id FOR UPDATE');
                $product->execute(['id' => $productId]);
                $row = $product->fetch();
                if (!$row || $row['disponibilidad'] !== 'Disponible') {
                    JsonResponse::error('No se puede agregar un producto inexistente o no disponible.', 422);
                }
                if ((int)$row['stock'] < $quantity) {
                    JsonResponse::error('No hay existencias suficientes para uno de los productos.', 409);
                }
                $price = round((float)$row['precio'], 2);
                $db->prepare('INSERT INTO tbl_detalle_pedidos (id_pedido,id_producto,cantidad,precio_unitario,subtotal) VALUES (:order,:product,:quantity,:price,:subtotal)')
                    ->execute(['order' => $orderId, 'product' => $productId, 'quantity' => $quantity, 'price' => $price, 'subtotal' => round($quantity * $price, 2)]);
            }
            $db->prepare('UPDATE tbl_mesas SET estado="Ocupada" WHERE id_mesa=:id')->execute(['id' => $table['id_mesa']]);
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        self::show($orderId);
    }

    public static function action(int $id): void
    {
        AuthMiddleware::user();
        $input = Request::json();
        $action = Request::enum($input, 'accion', ['preparar', 'listo', 'entregar', 'cancelar']);
        $db = self::db();
        $db->beginTransaction();
        try {
            $statement = $db->prepare('SELECT * FROM tbl_pedidos WHERE id_pedido=:id FOR UPDATE');
            $statement->execute(['id' => $id]);
            $order = $statement->fetch();
            if (!$order) {
                JsonResponse::error('Pedido no encontrado.', 404);
            }
            $allowed = match ($action) {
                'preparar' => ['Pendiente'],
                'listo' => ['En preparación'],
                'entregar' => ['Listo'],
                'cancelar' => ['Pendiente'],
            };
            if (!in_array($order['estado'], $allowed, true)) {
                JsonResponse::error('La transición de estado no está permitida.', 409);
            }
            if ($action === 'preparar') {
                self::deductInventory($id);
            }
            $state = match ($action) {
                'preparar' => 'En preparación',
                'listo' => 'Listo',
                'entregar' => 'Entregado',
                'cancelar' => 'Cancelado',
            };
            $db->prepare('UPDATE tbl_pedidos SET estado=:state WHERE id_pedido=:id')->execute(['state' => $state, 'id' => $id]);
            if ($action === 'entregar') {
                $sale = $db->prepare('SELECT id_venta FROM tbl_ventas WHERE id_pedido=:id');
                $sale->execute(['id' => $id]);
                if (!$sale->fetchColumn()) {
                    $totalStatement = $db->prepare('SELECT COALESCE(SUM(subtotal),0) FROM tbl_detalle_pedidos WHERE id_pedido=:id');
                    $totalStatement->execute(['id' => $id]);
                    $db->prepare('INSERT INTO tbl_ventas (fecha,hora,total,estado,id_pedido) VALUES (CURDATE(),CURTIME(),:total,"Pendiente",:id)')
                        ->execute(['total' => round((float)$totalStatement->fetchColumn(), 2), 'id' => $id]);
                }
            }
            if ($action === 'cancelar') {
                $db->prepare('UPDATE tbl_mesas SET estado="Disponible" WHERE id_mesa=:id')->execute(['id' => $order['id_mesa']]);
            }
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        self::show($id);
    }

    private static function deductInventory(int $orderId): void
    {
        $details = self::db()->prepare('SELECT id_producto, cantidad FROM tbl_detalle_pedidos WHERE id_pedido=:id');
        $details->execute(['id' => $orderId]);
        foreach ($details->fetchAll() as $detail) {
            $stock = self::db()->prepare('SELECT cantidad_actual FROM tbl_inventario WHERE id_producto=:id FOR UPDATE');
            $stock->execute(['id' => $detail['id_producto']]);
            $available = $stock->fetchColumn();
            if ($available === false || (int)$available < (int)$detail['cantidad']) {
                JsonResponse::error('No hay existencias suficientes para preparar el pedido.', 409);
            }
            $exists = self::db()->prepare('SELECT 1 FROM tbl_movimientos_inventario WHERE id_pedido=:order AND id_producto=:product');
            $exists->execute(['order' => $orderId, 'product' => $detail['id_producto']]);
            if ($exists->fetchColumn()) {
                continue;
            }
            self::db()->prepare('UPDATE tbl_inventario SET cantidad_actual=cantidad_actual-:quantity, fecha_actualizacion=NOW() WHERE id_producto=:id')
                ->execute(['quantity' => $detail['cantidad'], 'id' => $detail['id_producto']]);
            self::db()->prepare('INSERT INTO tbl_movimientos_inventario (tipo_movimiento,cantidad,fecha,motivo,id_producto,id_pedido) VALUES ("Salida",:quantity,NOW(),:reason,:id,:order)')
                ->execute(['quantity' => $detail['cantidad'], 'reason' => "Preparación del pedido #$orderId", 'id' => $detail['id_producto'], 'order' => $orderId]);
        }
    }

    private static function table(int $id): array
    {
        $statement = self::db()->prepare('SELECT * FROM tbl_mesas WHERE id_mesa=:id');
        $statement->execute(['id' => $id]);
        $table = $statement->fetch();
        if (!$table) {
            JsonResponse::error('La mesa indicada no existe.', 422);
        }
        return $table;
    }

    private static function groupItems(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $product = Request::integer($item, 'id_producto');
            $quantity = Request::integer($item, 'cantidad');
            $grouped[$product] = [
                'id_producto' => $product,
                'cantidad' => ($grouped[$product]['cantidad'] ?? 0) + $quantity,
            ];
        }
        return array_values($grouped);
    }

    private static function ensureExists(string $table, string $key, int $id): void
    {
        $allowed = 'tbl_clientes' === $table && 'id_cliente' === $key;
        $statement = self::db()->prepare($allowed ? 'SELECT 1 FROM tbl_clientes WHERE id_cliente=:id' : 'SELECT 1 FROM (SELECT 0) x WHERE 0');
        $statement->execute(['id' => $id]);
        if (!$statement->fetchColumn()) {
            JsonResponse::error('El cliente indicado no existe.', 422);
        }
    }
}
