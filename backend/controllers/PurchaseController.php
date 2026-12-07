<?php

declare(strict_types=1);

final class PurchaseController extends BaseModel
{
    public static function index(): void
    {
        AuthMiddleware::role('Administrador');
        $rows = self::db()->query(
            'SELECT c.*, p.nombre_proveedor FROM tbl_compras c JOIN tbl_proveedores p ON p.id_proveedor=c.id_proveedor ORDER BY c.fecha DESC,c.id_compra DESC'
        )->fetchAll();
        JsonResponse::send(true, 'Compras consultadas.', $rows);
    }

    public static function show(int $id): void
    {
        AuthMiddleware::role('Administrador');
        $purchase = self::find('tbl_compras', 'id_compra', $id);
        $details = self::db()->prepare('SELECT d.*, p.nombre_producto FROM tbl_detalle_compras d JOIN tbl_productos p ON p.id_producto=d.id_producto WHERE d.id_compra=:id');
        $details->execute(['id' => $id]);
        $purchase['detalles'] = $details->fetchAll();
        JsonResponse::send(true, 'Compra consultada.', $purchase);
    }

    public static function create(): void
    {
        AuthMiddleware::role('Administrador');
        $input = Request::json();
        $supplier = Request::integer($input, 'id_proveedor');
        $provider = self::db()->prepare('SELECT estado FROM tbl_proveedores WHERE id_proveedor=:id');
        $provider->execute(['id' => $supplier]);
        if ($provider->fetchColumn() !== 'Activo') {
            JsonResponse::error('El proveedor debe existir y estar activo.', 422);
        }
        $items = $input['detalles'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            JsonResponse::error('La compra debe contener al menos un producto.', 422);
        }
        $items = self::groupItems($items);
        $db = self::db();
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO tbl_compras (fecha,total,estado,id_proveedor) VALUES (:date,0,"Pendiente",:supplier)')
                ->execute(['date' => Request::date($input, 'fecha'), 'supplier' => $supplier]);
            $id = (int)$db->lastInsertId();
            $total = 0.0;
            foreach ($items as $item) {
                $product = Request::integer($item, 'id_producto');
                $quantity = Request::integer($item, 'cantidad');
                $cost = Request::decimal($item, 'costo_unitario');
                $exists = $db->prepare('SELECT 1 FROM tbl_productos WHERE id_producto=:id');
                $exists->execute(['id' => $product]);
                if (!$exists->fetchColumn()) {
                    JsonResponse::error('Un producto de la compra no existe.', 422);
                }
                $subtotal = round($quantity * $cost, 2);
                $db->prepare('INSERT INTO tbl_detalle_compras (id_compra,id_producto,cantidad,costo_unitario,subtotal) VALUES (:purchase,:product,:quantity,:cost,:subtotal)')
                    ->execute(['purchase' => $id, 'product' => $product, 'quantity' => $quantity, 'cost' => $cost, 'subtotal' => $subtotal]);
                $total += $subtotal;
            }
            $db->prepare('UPDATE tbl_compras SET total=:total WHERE id_compra=:id')->execute(['total' => round($total, 2), 'id' => $id]);
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        self::show($id);
    }

    private static function groupItems(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $product = Request::integer($item, 'id_producto');
            $quantity = Request::integer($item, 'cantidad');
            $cost = Request::decimal($item, 'costo_unitario');
            $key = $product . ':' . number_format($cost, 2, '.', '');
            $grouped[$key] = [
                'id_producto' => $product,
                'cantidad' => ($grouped[$key]['cantidad'] ?? 0) + $quantity,
                'costo_unitario' => $cost,
            ];
        }
        return array_values($grouped);
    }

    public static function action(int $id): void
    {
        AuthMiddleware::role('Administrador');
        $action = Request::enum(Request::json(), 'accion', ['completar', 'cancelar']);
        $db = self::db();
        $db->beginTransaction();
        try {
            $purchaseStatement = $db->prepare('SELECT * FROM tbl_compras WHERE id_compra=:id FOR UPDATE');
            $purchaseStatement->execute(['id' => $id]);
            $purchase = $purchaseStatement->fetch();
            if (!$purchase || $purchase['estado'] !== 'Pendiente') {
                JsonResponse::error('La compra no está disponible para esta operación.', 409);
            }
            if ($action === 'completar') {
                $details = $db->prepare(
                    'SELECT id_producto,SUM(cantidad) cantidad FROM tbl_detalle_compras WHERE id_compra=:id GROUP BY id_producto FOR UPDATE'
                );
                $details->execute(['id' => $id]);
                foreach ($details->fetchAll() as $detail) {
                    $exists = $db->prepare('SELECT 1 FROM tbl_movimientos_inventario WHERE id_compra=:purchase AND id_producto=:product');
                    $exists->execute(['purchase' => $id, 'product' => $detail['id_producto']]);
                    if ($exists->fetchColumn()) {
                        continue;
                    }
                    $inventory = $db->prepare('UPDATE tbl_inventario SET cantidad_actual=cantidad_actual+:quantity,fecha_actualizacion=NOW() WHERE id_producto=:id');
                    $inventory->execute(['quantity' => $detail['cantidad'], 'id' => $detail['id_producto']]);
                    if ($inventory->rowCount() === 0) {
                        $db->prepare('INSERT INTO tbl_inventario (cantidad_actual,stock_minimo,fecha_actualizacion,id_producto) VALUES (:quantity,0,NOW(),:id)')
                            ->execute(['quantity' => $detail['cantidad'], 'id' => $detail['id_producto']]);
                    }
                    $db->prepare('INSERT INTO tbl_movimientos_inventario (tipo_movimiento,cantidad,fecha,motivo,id_producto,id_compra) VALUES ("Entrada",:quantity,NOW(),:reason,:product,:purchase)')
                        ->execute(['quantity' => $detail['cantidad'], 'reason' => "Compra #$id completada", 'product' => $detail['id_producto'], 'purchase' => $id]);
                }
                $state = 'Completada';
            } else {
                $state = 'Cancelada';
            }
            $db->prepare('UPDATE tbl_compras SET estado=:state WHERE id_compra=:id')->execute(['state' => $state, 'id' => $id]);
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
        self::show($id);
    }
}
