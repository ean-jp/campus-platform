<?php
declare(strict_types=1);

use App\Controllers\Admin\ActivityController;
use App\Controllers\Admin\CategoryController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\ReportController;
use App\Controllers\Admin\ServiceController;
use App\Controllers\Admin\UserController;
use App\Controllers\Admin\VendorRequestController;
use App\Core\Router;

// P2 - admin APIs. Every controller method starts with $this->admin() (requireAdmin),
// and every POST/PATCH checks the CSRF token, so the checks live on the server.
// This file returns a function; index.php calls it with the router so these routes get added.
// REST pattern: GET = read, POST = create or do an action, PATCH = update part of something.
// {id} in a path is read by the controller as $params['id'].
return function (Router $router): void {
    // home
    $router->get('/api/v1/admin/me',    [DashboardController::class, 'me']);
    $router->get('/api/v1/admin/stats', [DashboardController::class, 'stats']);

    // vendor requests
    $router->get('/api/v1/admin/vendors',               [VendorRequestController::class, 'index']);
    $router->post('/api/v1/admin/vendors/{id}/status',  [VendorRequestController::class, 'setStatus']);

    // categories
    $router->get('/api/v1/admin/categories',         [CategoryController::class, 'index']);
    $router->post('/api/v1/admin/categories',        [CategoryController::class, 'store']);
    $router->patch('/api/v1/admin/categories/{id}',  [CategoryController::class, 'update']);

    // campus resources: services + providers
    $router->get('/api/v1/admin/services',         [ServiceController::class, 'services']);
    $router->post('/api/v1/admin/services',        [ServiceController::class, 'storeService']);
    $router->patch('/api/v1/admin/services/{id}',  [ServiceController::class, 'updateService']);
    $router->get('/api/v1/admin/providers',        [ServiceController::class, 'providers']);
    $router->post('/api/v1/admin/providers',       [ServiceController::class, 'storeProvider']);
    $router->patch('/api/v1/admin/providers/{id}', [ServiceController::class, 'updateProvider']);

    // users
    $router->get('/api/v1/admin/users',              [UserController::class, 'index']);
    $router->post('/api/v1/admin/users/{id}/status', [UserController::class, 'setStatus']);

    // reported products
    $router->get('/api/v1/admin/reports',               [ReportController::class, 'index']);
    $router->post('/api/v1/admin/reports/{id}/action',  [ReportController::class, 'act']);

    // orders and bookings overview (read-only; never shows counselling notes)
    $router->get('/api/v1/admin/orders',   [ActivityController::class, 'orders']);
    $router->get('/api/v1/admin/bookings', [ActivityController::class, 'bookings']);
};
