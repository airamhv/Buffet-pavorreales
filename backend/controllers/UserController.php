<?php

declare(strict_types=1);

final class UserController extends BaseModel
{
    public static function index(): void
    {
        AuthMiddleware::role('Administrador');
        $rows = self::db()->query(
            'SELECT u.id_usuario, u.usuario, u.tipo_usuario, u.estado, e.id_empleado, CONCAT_WS(" ", e.nombre, e.apellido_paterno) empleado
             FROM tbl_usuarios u LEFT JOIN tbl_empleados e ON e.id_usuario=u.id_usuario ORDER BY u.usuario'
        )->fetchAll();
        JsonResponse::send(true, 'Usuarios consultados.', $rows);
    }

    public static function save(?int $id = null): void
    {
        AuthMiddleware::role('Administrador');
        $input = Request::json();
        $usuario = Request::requiredString($input, 'usuario', 50);
        $role = Request::enum($input, 'tipo_usuario', ['Administrador', 'Empleado']);
        $state = Request::enum($input, 'estado', ['Activo', 'Inactivo']);
        $password = trim((string)($input['contrasena'] ?? ''));

        if (!$id && strlen($password) < 8) {
            JsonResponse::error('La contraseña debe contener al menos 8 caracteres.', 422);
        }
        try {
            if ($id) {
                self::find('tbl_usuarios', 'id_usuario', $id);
                if ($password !== '') {
                    if (strlen($password) < 8) {
                        JsonResponse::error('La contraseña debe contener al menos 8 caracteres.', 422);
                    }
                    self::db()->prepare('UPDATE tbl_usuarios SET usuario=:usuario, contrasena=:password, tipo_usuario=:role, estado=:state WHERE id_usuario=:id')
                        ->execute(['usuario' => $usuario, 'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role, 'state' => $state, 'id' => $id]);
                } else {
                    self::db()->prepare('UPDATE tbl_usuarios SET usuario=:usuario, tipo_usuario=:role, estado=:state WHERE id_usuario=:id')
                        ->execute(['usuario' => $usuario, 'role' => $role, 'state' => $state, 'id' => $id]);
                }
            } else {
                self::db()->prepare('INSERT INTO tbl_usuarios (usuario, contrasena, tipo_usuario, estado) VALUES (:usuario, :password, :role, :state)')
                    ->execute(['usuario' => $usuario, 'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role, 'state' => $state]);
                $id = (int)self::db()->lastInsertId();
            }
        } catch (PDOException $exception) {
            JsonResponse::error('No se pudo guardar. Verifica que el usuario sea único.', 409);
        }
        JsonResponse::send(true, 'Usuario guardado correctamente.', self::find('tbl_usuarios', 'id_usuario', $id));
    }

    public static function status(int $id): void
    {
        AuthMiddleware::role('Administrador');
        $input = Request::json();
        $state = Request::enum($input, 'estado', ['Activo', 'Inactivo']);
        self::find('tbl_usuarios', 'id_usuario', $id);
        if ((int)($_SESSION['user']['id_usuario'] ?? 0) === $id && $state === 'Inactivo') {
            JsonResponse::error('No puedes desactivar tu propia cuenta durante la sesión.', 409);
        }
        self::db()->prepare('UPDATE tbl_usuarios SET estado=:state WHERE id_usuario=:id')->execute(['state' => $state, 'id' => $id]);
        JsonResponse::send(true, 'Estado del usuario actualizado.');
    }
}
