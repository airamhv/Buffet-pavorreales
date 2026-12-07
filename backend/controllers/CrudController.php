<?php

declare(strict_types=1);

final class CrudController extends BaseModel
{
    private const DEFINITIONS = [
        'empleados' => ['table' => 'tbl_empleados', 'key' => 'id_empleado', 'role' => 'Administrador', 'fields' => ['nombre', 'apellido_paterno', 'apellido_materno', 'telefono', 'puesto', 'fecha_contratacion', 'estado', 'id_usuario']],
        'clientes' => ['table' => 'tbl_clientes', 'key' => 'id_cliente', 'role' => null, 'fields' => ['nombre', 'apellido_paterno', 'apellido_materno', 'telefono', 'correo']],
        'mesas' => ['table' => 'tbl_mesas', 'key' => 'id_mesa', 'role' => null, 'fields' => ['numero_mesa', 'capacidad', 'estado']],
        'categorias' => ['table' => 'tbl_categorias', 'key' => 'id_categoria', 'role' => 'Administrador', 'fields' => ['nombre_categoria', 'descripcion', 'estado']],
        'productos' => ['table' => 'tbl_productos', 'key' => 'id_producto', 'role' => 'Administrador', 'fields' => ['nombre_producto', 'descripcion', 'precio', 'disponibilidad', 'id_categoria']],
        'proveedores' => ['table' => 'tbl_proveedores', 'key' => 'id_proveedor', 'role' => 'Administrador', 'fields' => ['nombre_proveedor', 'telefono', 'correo', 'direccion', 'estado']],
    ];

    public static function index(string $resource): void
    {
        AuthMiddleware::user();
        $definition = self::definition($resource);
        if ($resource === 'proveedores') {
            AuthMiddleware::role('Administrador');
        }
        if ($resource === 'productos') {
            $sql = 'SELECT p.*, c.nombre_categoria, COALESCE(i.cantidad_actual, 0) cantidad_actual, COALESCE(i.stock_minimo, 0) stock_minimo FROM tbl_productos p JOIN tbl_categorias c ON c.id_categoria=p.id_categoria LEFT JOIN tbl_inventario i ON i.id_producto=p.id_producto ORDER BY p.nombre_producto';
        } elseif ($resource === 'empleados') {
            $sql = 'SELECT e.*, u.usuario, u.tipo_usuario FROM tbl_empleados e LEFT JOIN tbl_usuarios u ON u.id_usuario=e.id_usuario ORDER BY e.apellido_paterno, e.nombre';
        } else {
            $sql = sprintf('SELECT * FROM %s ORDER BY %s DESC', $definition['table'], $definition['key']);
        }
        JsonResponse::send(true, 'Registros consultados.', self::db()->query($sql)->fetchAll());
    }

    public static function save(string $resource, ?int $id = null): void
    {
        $definition = self::definition($resource);
        self::authorizeWrite($definition);
        $input = Request::json();
        $data = self::validated($resource, $input, $id);
        $isNew = $id === null;
        $columns = array_keys($data);
        $params = array_combine(array_map(fn($column) => ":$column", $columns), array_values($data));

        try {
            if ($id === null) {
                $placeholders = implode(', ', array_keys($params));
                $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $definition['table'], implode(', ', $columns), $placeholders);
                self::db()->prepare($sql)->execute($params);
                $id = (int)self::db()->lastInsertId();
                if ($resource === 'productos') {
                    self::db()->prepare('INSERT INTO tbl_inventario (cantidad_actual, stock_minimo, fecha_actualizacion, id_producto) VALUES (0, 0, NOW(), :id)')->execute(['id' => $id]);
                }
            } else {
                self::find($definition['table'], $definition['key'], $id);
                $assignments = implode(', ', array_map(fn($column) => "$column=:$column", $columns));
                $statement = self::db()->prepare(sprintf('UPDATE %s SET %s WHERE %s=:record_id', $definition['table'], $assignments, $definition['key']));
                $statement->execute($params + ['record_id' => $id]);
            }
            JsonResponse::send(true, $isNew ? 'Registro creado.' : 'Registro actualizado.', self::find($definition['table'], $definition['key'], $id));
        } catch (PDOException $exception) {
            self::databaseError($exception);
        }
    }

    public static function status(string $resource, int $id): void
    {
        $definition = self::definition($resource);
        self::authorizeWrite($definition);
        $input = Request::json();
        $stateField = $resource === 'mesas' ? 'estado' : ($resource === 'productos' ? 'disponibilidad' : 'estado');
        $allowed = $resource === 'mesas'
            ? ['Disponible', 'Ocupada', 'Reservada']
            : ($resource === 'productos' ? ['Disponible', 'No disponible'] : ['Activo', 'Inactivo']);
        $state = Request::enum($input, $stateField, $allowed);
        if ($resource === 'clientes') {
            JsonResponse::error('Los clientes no se eliminan porque forman parte del historial.', 409);
        }
        self::find($definition['table'], $definition['key'], $id);
        self::db()->prepare("UPDATE {$definition['table']} SET $stateField=:state WHERE {$definition['key']}=:id")->execute(['state' => $state, 'id' => $id]);
        JsonResponse::send(true, 'Estado actualizado.');
    }

    private static function definition(string $resource): array
    {
        if (!isset(self::DEFINITIONS[$resource])) {
            JsonResponse::error('Recurso no encontrado.', 404);
        }
        return self::DEFINITIONS[$resource];
    }

    private static function authorizeWrite(array $definition): void
    {
        if ($definition['role'] === 'Administrador') {
            AuthMiddleware::role('Administrador');
        } else {
            AuthMiddleware::user();
        }
    }

    private static function validated(string $resource, array $input, ?int $id): array
    {
        $data = array_intersect_key($input, array_flip(self::DEFINITIONS[$resource]['fields']));
        return match ($resource) {
            'clientes' => array_merge($data, [
                'nombre' => Request::requiredString($input, 'nombre', 50),
                'apellido_paterno' => Request::requiredString($input, 'apellido_paterno', 50),
                'apellido_materno' => trim((string)($input['apellido_materno'] ?? '')),
                'telefono' => Request::requiredString($input, 'telefono', 15),
                'correo' => filter_var($input['correo'] ?? '', FILTER_VALIDATE_EMAIL) ?: null,
            ]),
            'mesas' => array_merge($data, [
                'numero_mesa' => Request::integer($input, 'numero_mesa'),
                'capacidad' => Request::integer($input, 'capacidad'),
                'estado' => Request::enum($input, 'estado', ['Disponible', 'Ocupada', 'Reservada']),
            ]),
            'categorias' => array_merge($data, [
                'nombre_categoria' => Request::requiredString($input, 'nombre_categoria', 50),
                'descripcion' => trim((string)($input['descripcion'] ?? '')) ?: null,
                'estado' => Request::enum($input, 'estado', ['Activo', 'Inactivo']),
            ]),
            'productos' => array_merge($data, [
                'nombre_producto' => Request::requiredString($input, 'nombre_producto', 100),
                'descripcion' => trim((string)($input['descripcion'] ?? '')) ?: null,
                'precio' => Request::decimal($input, 'precio'),
                'disponibilidad' => Request::enum($input, 'disponibilidad', ['Disponible', 'No disponible']),
                'id_categoria' => self::existingId('tbl_categorias', 'id_categoria', $input, 'id_categoria'),
            ]),
            'proveedores' => array_merge($data, [
                'nombre_proveedor' => Request::requiredString($input, 'nombre_proveedor', 100),
                'telefono' => Request::requiredString($input, 'telefono', 15),
                'correo' => filter_var($input['correo'] ?? '', FILTER_VALIDATE_EMAIL) ?: null,
                'direccion' => trim((string)($input['direccion'] ?? '')) ?: null,
                'estado' => Request::enum($input, 'estado', ['Activo', 'Inactivo']),
            ]),
            'empleados' => self::employee($input),
            default => $data,
        };
    }

    private static function employee(array $input): array
    {
        $idUsuario = $input['id_usuario'] ?? null;
        if ($idUsuario !== null && $idUsuario !== '') {
            $idUsuario = self::existingId('tbl_usuarios', 'id_usuario', $input, 'id_usuario');
        } else {
            $idUsuario = null;
        }
        return [
            'nombre' => Request::requiredString($input, 'nombre', 50),
            'apellido_paterno' => Request::requiredString($input, 'apellido_paterno', 50),
            'apellido_materno' => trim((string)($input['apellido_materno'] ?? '')) ?: null,
            'telefono' => trim((string)($input['telefono'] ?? '')) ?: null,
            'puesto' => Request::requiredString($input, 'puesto', 50),
            'fecha_contratacion' => Request::date($input, 'fecha_contratacion'),
            'estado' => Request::enum($input, 'estado', ['Activo', 'Inactivo']),
            'id_usuario' => $idUsuario,
        ];
    }

    private static function existingId(string $table, string $key, array $input, string $field): int
    {
        $id = Request::integer($input, $field);
        $allowed = [
            'tbl_usuarios' => 'id_usuario',
            'tbl_categorias' => 'id_categoria',
        ];
        $statement = self::db()->prepare("SELECT 1 FROM $table WHERE $key=:id");
        $statement->execute(['id' => $id]);
        if (($allowed[$table] ?? '') !== $key || !$statement->fetchColumn()) {
            JsonResponse::error('La relación indicada no existe.', 422, [$field => 'Registro no encontrado.']);
        }
        return $id;
    }

    private static function databaseError(PDOException $exception): never
    {
        $message = match ($exception->getCode()) {
            '23000' => 'No se pudo guardar porque existe un dato duplicado o una relación inválida.',
            default => 'No fue posible guardar el registro.',
        };
        JsonResponse::error($message, 409);
    }
}
