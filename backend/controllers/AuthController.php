<?php

declare(strict_types=1);

final class AuthController
{
    public static function login(): void
    {
        $input = Request::json();
        $usuario = Request::requiredString($input, 'usuario', 50);
        $password = Request::requiredString($input, 'contrasena');
        $statement = Database::connection()->prepare(
            'SELECT id_usuario, usuario, contrasena, tipo_usuario, estado FROM tbl_usuarios WHERE usuario = :usuario'
        );
        $statement->execute(['usuario' => $usuario]);
        $user = $statement->fetch();

        if (!$user || !password_verify($password, (string)$user['contrasena'])) {
            JsonResponse::error('Usuario o contraseña incorrectos.', 401);
        }
        if ($user['estado'] !== 'Activo') {
            JsonResponse::error('La cuenta está inactiva. Contacta al administrador.', 403);
        }
        unset($user['contrasena']);
        AuthMiddleware::login($user);
        JsonResponse::send(true, 'Bienvenido al sistema.', $user);
    }

    public static function me(): void
    {
        JsonResponse::send(true, 'Sesión activa.', AuthMiddleware::user());
    }

    public static function csrf(): void
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        JsonResponse::send(true, 'Token de seguridad generado.', ['token' => $_SESSION['csrf']]);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        JsonResponse::send(true, 'Sesión cerrada correctamente.');
    }
}
