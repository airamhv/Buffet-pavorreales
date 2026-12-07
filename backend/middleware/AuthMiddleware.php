<?php

declare(strict_types=1);

final class AuthMiddleware
{
    public static function user(): array
    {
        if (empty($_SESSION['user'])) {
            JsonResponse::error('Tu sesión no está activa. Inicia sesión nuevamente.', 401);
        }
        return $_SESSION['user'];
    }

    public static function role(string ...$roles): array
    {
        $user = self::user();
        if (!in_array($user['tipo_usuario'], $roles, true)) {
            JsonResponse::error('No tienes permisos para realizar esta operación.', 403);
        }
        return $user;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id_usuario' => (int)$user['id_usuario'],
            'usuario' => $user['usuario'],
            'tipo_usuario' => $user['tipo_usuario'],
        ];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}
