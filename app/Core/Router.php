<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;   // any error or exception

/**
 * Tiny router. Register routes in config/routes/<yourname>.php:
 *
 *   return function (Router $router): void {
 *       $router->get('/api/v1/categories', [CategoryController::class, 'index']);
 *       $router->post('/api/v1/cart/items', [CartController::class, 'add'], [[AuthMiddleware::class, 'requireLogin']]);
 *       $router->get('/api/v1/items/{id}', fn(array $p) => Response::success(['id' => $p['id']]));
 *   };
 *
 * Handler  = closure or [ClassName::class, 'method'] (method is static or the class has a no-arg constructor).
 * Middleware = list of the same kind of callables, run in order before the handler.
 * Handlers receive an array of URL parameters ({id} => $params['id']).
 */
// REST: the same URL can do different things depending on the HTTP method,
// e.g. GET /api/v1/items reads products, POST /api/v1/items creates one.
final class Router
{
    // every registered route: method, URL pattern (regex), handler and middleware
    private array $routes = [];

    // One short helper per HTTP method. GET = read, POST = create, PATCH/PUT = update, DELETE = remove.
    public function get(string $path, callable|array $handler, array $middleware = []): void    { $this->add('GET', $path, $handler, $middleware); }
    public function post(string $path, callable|array $handler, array $middleware = []): void   { $this->add('POST', $path, $handler, $middleware); }
    public function patch(string $path, callable|array $handler, array $middleware = []): void  { $this->add('PATCH', $path, $handler, $middleware); }
    public function put(string $path, callable|array $handler, array $middleware = []): void    { $this->add('PUT', $path, $handler, $middleware); }
    public function delete(string $path, callable|array $handler, array $middleware = []): void { $this->add('DELETE', $path, $handler, $middleware); }

    // Save a route. '/api/v1/items/{id}' becomes the regex #^/api/v1/items/(?P<id>[^/]+)$#
    // so {id} can later be read by name from the match.
    private function add(string $method, string $path, callable|array $handler, array $middleware): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($path, '/') ?: '/') . '$#';
        $this->routes[] = compact('method', 'regex', 'handler', 'middleware');   // compact() = ['method' => $method, 'regex' => $regex, ...]
    }

    // Find the route for this request and run its middleware, then its handler.
    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';   // drop the ?query part

        // Works when the app lives in a subfolder (e.g. /campus-platform/public)
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));   // '/campus-platform/public/api/v1/items' -> '/api/v1/items'
        }
        $path = rtrim($path, '/') ?: '/';           // '/api/v1/items/' and '/api/v1/items' are the same route
        $isApi = str_starts_with($path, '/api/');   // API errors are sent as JSON, others as plain text

        try {
            $pathMatched = false;   // remembers if the URL existed but with another method (for 405)
            foreach ($this->routes as $route) {
                if (!preg_match($route['regex'], $path, $m)) {   // URL does not fit this route: try the next
                    continue;
                }
                $pathMatched = true;
                if ($route['method'] !== $method) {              // right URL, wrong method (e.g. GET instead of POST)
                    continue;
                }
                // keep only the NAMED parts of the match, e.g. ['id' => '5']
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                // middleware runs first (e.g. requireLogin); if a check fails it sends an error and the script stops
                foreach ($route['middleware'] as $mw) {
                    self::call($mw, $params);
                }
                self::call($route['handler'], $params);          // run the controller function
                return;
            }
            // 404 = no such URL; 405 = URL exists but not for this method
            $this->fail($isApi, $pathMatched ? 405 : 404, $pathMatched ? 'Method not allowed' : 'Not found');
        } catch (Throwable $e) {
            // unexpected crash: log the details for us, show only a vague message to the user
            error_log($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $this->fail($isApi, 500, 'Something went wrong');
        }
    }

    // Run a handler. [ClassName, 'method'] is turned into a real callable first.
    private static function call(callable|array $target, array $params): mixed
    {
        if (is_array($target) && is_string($target[0])) {
            $ref = new \ReflectionMethod($target[0], $target[1]);   // Reflection lets us ask "is this method static?"
            // static methods are called on the class; others need a new object first
            $target = $ref->isStatic() ? [$target[0], $target[1]] : [new $target[0](), $target[1]];
        }
        return $target($params);   // the URL parameters are passed in as one array
    }

    // Send an error: JSON for /api/ URLs, plain text otherwise.
    private function fail(bool $isApi, int $status, string $message): void
    {
        if ($isApi) {
            Response::error($message, $status);   // this stops the script
        }
        http_response_code($status);
        echo $message;
    }
}
