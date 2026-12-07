<?php

declare(strict_types=1);

final class Request
{
    public static function json(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            JsonResponse::error('El cuerpo JSON no es válido.', 422);
        }
        return $data;
    }

    public static function requiredString(array $data, string $field, int $max = 255): string
    {
        $value = trim((string)($data[$field] ?? ''));
        if ($value === '' || mb_strlen($value) > $max) {
            JsonResponse::error("El campo $field es obligatorio.", 422, [$field => "Debe contener entre 1 y $max caracteres."]);
        }
        return $value;
    }

    public static function integer(array $data, string $field, int $min = 1): int
    {
        if (!array_key_exists($field, $data) || filter_var($data[$field], FILTER_VALIDATE_INT) === false) {
            JsonResponse::error("El campo $field debe ser numérico.", 422, [$field => 'Valor entero inválido.']);
        }
        $value = (int)$data[$field];
        if ($value < $min) {
            JsonResponse::error("El campo $field está fuera de rango.", 422, [$field => "Debe ser mayor o igual que $min."]);
        }
        return $value;
    }

    public static function decimal(array $data, string $field, float $min = 0.01): float
    {
        $value = filter_var($data[$field] ?? null, FILTER_VALIDATE_FLOAT);
        if ($value === false || $value < $min) {
            JsonResponse::error("El campo $field debe ser mayor o igual que $min.", 422, [$field => 'Importe inválido.']);
        }
        return (float)$value;
    }

    public static function enum(array $data, string $field, array $allowed): string
    {
        $value = (string)($data[$field] ?? '');
        if (!in_array($value, $allowed, true)) {
            JsonResponse::error("El valor de $field no está permitido.", 422, [$field => 'Valor inválido.']);
        }
        return $value;
    }

    public static function date(array $data, string $field): string
    {
        $value = (string)($data[$field] ?? '');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            JsonResponse::error("El campo $field debe tener formato AAAA-MM-DD.", 422);
        }
        return $value;
    }

    public static function time(array $data, string $field): string
    {
        $value = (string)($data[$field] ?? '');
        $time = DateTimeImmutable::createFromFormat('!H:i', substr($value, 0, 5));
        if (!$time || $time->format('H:i') !== substr($value, 0, 5)) {
            JsonResponse::error("El campo $field debe tener formato HH:MM.", 422);
        }
        return $time->format('H:i:s');
    }
}
