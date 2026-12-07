<?php

declare(strict_types=1);

final class JsonResponse
{
    public static function send(bool $success, string $message, mixed $data = null, array $errors = [], int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            ['success' => $success, 'message' => $message, 'data' => $data, 'errors' => $errors],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }

    public static function error(string $message, int $status = 400, array $errors = []): never
    {
        self::send(false, $message, null, $errors, $status);
    }
}
