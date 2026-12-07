<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

spl_autoload_register(function (string $class): void {
    $directories = ['helpers', 'middleware', 'models', 'controllers'];
    foreach ($directories as $directory) {
        $file = __DIR__ . "/../$directory/$class.php";
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

ini_set('display_errors', '0');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'secure' => (bool)app_env('APP_HTTPS', '0'),
    'samesite' => 'Lax',
]);
session_start();
SecurityMiddleware::headers();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    CsrfMiddleware::verify();
    $method = $_SERVER['REQUEST_METHOD'];
    $route = $_GET['route'] ?? ($_SERVER['PATH_INFO'] ?? '');
    if ($route === '') {
        $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '';
        $marker = '/api/';
        $position = stripos($uri, $marker);
        $route = $position === false ? $uri : substr($uri, $position + strlen($marker));
    }
    $segments = array_values(array_filter(explode('/', trim((string)$route, '/')), 'strlen'));
    if (($segments[0] ?? '') === 'api') {
        array_shift($segments);
    }
    $resource = $segments[0] ?? '';
    $id = isset($segments[1]) && ctype_digit($segments[1]) ? (int)$segments[1] : null;
    $operation = $segments[1] ?? null;
    if ($id !== null) {
        $operation = $segments[2] ?? null;
    }

    if ($resource === 'auth') {
        match ($operation . ':' . $method) {
            'login:POST' => AuthController::login(),
            'logout:POST' => AuthController::logout(),
            'me:GET' => AuthController::me(),
            'csrf:GET' => AuthController::csrf(),
            default => JsonResponse::error('Endpoint no encontrado.', 404),
        };
    }
    if ($resource === 'dashboard' && $method === 'GET') {
        DashboardController::index();
    }
    if ($resource === 'reportes' && $method === 'GET') {
        ReportController::index($segments[1] ?? '');
    }

    AuthMiddleware::user();
    $crudResources = ['empleados', 'clientes', 'mesas', 'categorias', 'productos', 'proveedores'];
    if (in_array($resource, $crudResources, true)) {
        if ($method === 'GET' && $id === null) CrudController::index($resource);
        if ($method === 'POST' && $id === null) CrudController::save($resource);
        if ($method === 'PUT' && $id !== null) CrudController::save($resource, $id);
        if ($method === 'PATCH' && $id !== null) CrudController::status($resource, $id);
        JsonResponse::error('Operación no permitida.', 405);
    }

    match ($resource) {
        'usuarios' => match ($method) {
            'GET' => UserController::index(),
            'POST' => UserController::save(),
            'PUT' => UserController::save($id),
            'PATCH' => $id ? UserController::status($id) : JsonResponse::error('Usuario no indicado.', 422),
            default => JsonResponse::error('Operación no permitida.', 405),
        },
        'reservaciones' => match ($method) {
            'GET' => ReservationController::index(),
            'POST' => ReservationController::save(),
            'PUT' => ReservationController::save($id),
            'PATCH' => $id ? ReservationController::action($id) : JsonResponse::error('Reservación no indicada.', 422),
            default => JsonResponse::error('Operación no permitida.', 405),
        },
        'pedidos' => match ($method) {
            'GET' => $id ? OrderController::show($id) : OrderController::index(),
            'POST' => OrderController::create(),
            'PATCH' => $id ? OrderController::action($id) : JsonResponse::error('Pedido no indicado.', 422),
            default => JsonResponse::error('Operación no permitida.', 405),
        },
        'ventas' => match ($method) {
            'GET' => SaleController::index(),
            'POST' => SaleController::create(),
            'PATCH' => $id ? SaleController::action($id) : JsonResponse::error('Venta no indicada.', 422),
            default => JsonResponse::error('Operación no permitida.', 405),
        },
        'pagos' => match ($method) {
            'GET' => PaymentController::index(),
            'POST' => PaymentController::create(),
            'PATCH' => $id ? PaymentController::action($id) : JsonResponse::error('Pago no indicado.', 422),
            default => JsonResponse::error('Operación no permitida.', 405),
        },
        'inventario' => match ($method) {
            'GET' => InventoryController::index(),
            'PUT' => InventoryController::configure(),
            'POST' => InventoryController::createMovement(),
            default => JsonResponse::error('Operación no permitida.', 405),
        },
        'movimientos-inventario' => match ($method) {
            'GET' => InventoryController::movements(),
            'POST' => InventoryController::createMovement(),
            default => JsonResponse::error('Operación no permitida.', 405),
        },
        'compras' => match ($method) {
            'GET' => $id ? PurchaseController::show($id) : PurchaseController::index(),
            'POST' => PurchaseController::create(),
            'PATCH' => $id ? PurchaseController::action($id) : JsonResponse::error('Compra no indicada.', 422),
            default => JsonResponse::error('Operación no permitida.', 405),
        },
        default => JsonResponse::error('Endpoint no encontrado.', 404),
    };
} catch (PDOException $exception) {
    error_log('[Buffet] ' . $exception->getMessage());
    JsonResponse::error('Ocurrió un error de base de datos. Revisa la configuración del sistema.', 500);
} catch (Throwable $exception) {
    error_log('[Buffet] ' . $exception->getMessage());
    JsonResponse::error('No fue posible completar la operación.', 500);
}
