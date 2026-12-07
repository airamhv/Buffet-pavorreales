<?php

declare(strict_types=1);

final class CsrfMiddleware
{
    public static function verify(): void
    {
        if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if ($token === '' || !hash_equals((string)($_SESSION['csrf'] ?? ''), $token)) {
            JsonResponse::error('El token de seguridad expiró o no es válido.', 419);
        }
    }
}
