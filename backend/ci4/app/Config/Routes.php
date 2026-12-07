<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->setAutoRoute(false);
$routes->get('api/auth/csrf', 'Api\Auth::csrf');
$routes->post('api/auth/login', 'Api\Auth::login');
$routes->get('api/auth/me', 'Api\Auth::me', ['filter' => 'apiAuth']);
$routes->post('api/auth/logout', 'Api\Auth::logout', ['filter' => 'apiAuth']);
$routes->get('api/dashboard', 'Api\Dashboard::index', ['filter' => 'apiAuth']);
$routes->get('api/reportes/(:segment)', 'Api\Reports::index/$1', ['filter' => 'apiAuth']);
$routes->get('api/usuarios', 'Api\Users::index', ['filter' => 'apiAuth:Administrador']);
$routes->post('api/usuarios', 'Api\Users::save', ['filter' => 'apiAuth:Administrador']);
$routes->put('api/usuarios/(:num)', 'Api\Users::save/$1', ['filter' => 'apiAuth:Administrador']);
$routes->patch('api/usuarios/(:num)', 'Api\Users::status/$1', ['filter' => 'apiAuth:Administrador']);

foreach (['empleados', 'clientes', 'mesas', 'categorias', 'productos', 'proveedores'] as $resource) {
    $read = $resource === 'proveedores' ? 'apiAuth:Administrador' : 'apiAuth';
    $write = in_array($resource, ['clientes', 'mesas'], true) ? 'apiAuth' : 'apiAuth:Administrador';
    $routes->get("api/$resource", "Api\\Catalog::index/$resource", ['filter' => $read]);
    $routes->post("api/$resource", "Api\\Catalog::save/$resource", ['filter' => $write]);
    $routes->put("api/$resource/(:num)", "Api\\Catalog::save/$resource/\$1", ['filter' => $write]);
    $routes->patch("api/$resource/(:num)", "Api\\Catalog::status/$resource/\$1", ['filter' => $write]);
}
$routes->get('api/inventario', 'Api\Inventory::index', ['filter' => 'apiAuth']);
$routes->put('api/inventario', 'Api\Inventory::configure', ['filter' => 'apiAuth:Administrador']);
$routes->put('api/inventario/(:num)', 'Api\Inventory::configure', ['filter' => 'apiAuth:Administrador']);
$routes->post('api/inventario', 'Api\Inventory::createMovement', ['filter' => 'apiAuth:Administrador']);
$routes->get('api/movimientos-inventario', 'Api\Inventory::movements', ['filter' => 'apiAuth:Administrador']);
$routes->post('api/movimientos-inventario', 'Api\Inventory::createMovement', ['filter' => 'apiAuth:Administrador']);
$routes->get('api/reservaciones', 'Api\Reservations::index', ['filter' => 'apiAuth']);
$routes->post('api/reservaciones', 'Api\Reservations::save', ['filter' => 'apiAuth']);
$routes->put('api/reservaciones/(:num)', 'Api\Reservations::save/$1', ['filter' => 'apiAuth']);
$routes->patch('api/reservaciones/(:num)', 'Api\Reservations::action/$1', ['filter' => 'apiAuth']);
$routes->patch('api/reservaciones/(:num)/(:segment)', 'Api\Reservations::action/$1', ['filter' => 'apiAuth']);
$routes->get('api/pedidos', 'Api\Orders::index', ['filter' => 'apiAuth']);
$routes->get('api/pedidos/(:num)', 'Api\Orders::show/$1', ['filter' => 'apiAuth']);
$routes->post('api/pedidos', 'Api\Orders::create', ['filter' => 'apiAuth']);
$routes->patch('api/pedidos/(:num)', 'Api\Orders::action/$1', ['filter' => 'apiAuth']);
$routes->patch('api/pedidos/(:num)/(:segment)', 'Api\Orders::action/$1', ['filter' => 'apiAuth']);
$routes->get('api/ventas', 'Api\Sales::index', ['filter' => 'apiAuth']);
$routes->post('api/ventas', 'Api\Sales::create', ['filter' => 'apiAuth']);
$routes->patch('api/ventas/(:num)', 'Api\Sales::action/$1', ['filter' => 'apiAuth:Administrador']);
$routes->patch('api/ventas/(:num)/(:segment)', 'Api\Sales::action/$1', ['filter' => 'apiAuth:Administrador']);
$routes->get('api/pagos', 'Api\Payments::index', ['filter' => 'apiAuth']);
$routes->post('api/pagos', 'Api\Payments::create', ['filter' => 'apiAuth']);
$routes->patch('api/pagos/(:num)', 'Api\Payments::action/$1', ['filter' => 'apiAuth:Administrador']);
$routes->patch('api/pagos/(:num)/(:segment)', 'Api\Payments::action/$1', ['filter' => 'apiAuth:Administrador']);
$routes->get('api/compras', 'Api\Purchases::index', ['filter' => 'apiAuth:Administrador']);
$routes->get('api/compras/(:num)', 'Api\Purchases::show/$1', ['filter' => 'apiAuth:Administrador']);
$routes->post('api/compras', 'Api\Purchases::create', ['filter' => 'apiAuth:Administrador']);
$routes->patch('api/compras/(:num)', 'Api\Purchases::action/$1', ['filter' => 'apiAuth:Administrador']);
$routes->patch('api/compras/(:num)/(:segment)', 'Api\Purchases::action/$1', ['filter' => 'apiAuth:Administrador']);
