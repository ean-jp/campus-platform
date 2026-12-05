<?php
// index.php = the FRONT CONTROLLER: every API request (/api/v1/...) comes through this one file.
// public/.htaccess sends any URL that is not a real file here, then the Router picks the code to run.
declare(strict_types=1);   // strict types: PHP will not quietly turn "5" into 5 for typed parameters

use App\Core\Env;      // reads secret settings from the .env file
use App\Core\Router;   // matches the URL + method to a controller function (REST routing)

// BASE_PATH = the project folder (one level above public/), used to find app/, config/ and .env
define('BASE_PATH', dirname(__DIR__));

// All dates are kept in UTC (Ghana time), whatever the server's own clock zone is.
date_default_timezone_set('UTC');

// URL prefix the browser sees: '/campus-platform/public' on XAMPP, '' when a
// root .htaccess forwards the whole domain into public/.
$appBase = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');   // folder of this script in the URL
$requestPath = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);         // the path the browser asked for, without ?query
if ($appBase !== '' && !str_starts_with($requestPath, $appBase . '/')) {
    // the site is served without "/public" in the URL, so drop it from the prefix
    $appBase = (string) preg_replace('#/public$#', '', $appBase);
}
define('APP_BASE', $appBase);   // used by the PHP views to build correct links

// Autoload: App\Core\Router -> app/Core/Router.php
// PHP calls this the first time a class is used, so we never need a long list of require lines.
spl_autoload_register(function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {   // only our own classes (namespace App\...)
        return;
    }
    // turn the namespace into a file path: App\Models\User -> app/Models/User.php
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// Load secrets (database password, mail settings) from .env. That file is never pushed to GitHub.
Env::load(BASE_PATH . '/.env');

// Show PHP errors only while developing; in production errors are hidden so attackers learn nothing.
if (Env::get('APP_ENV') === 'development') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

$router = new Router();   // empty route table, filled in below

// Every file in config/routes/ registers its own routes (one file per person)
// Each route file returns a function; we call it with the router so it can add its routes.
foreach (glob(BASE_PATH . '/config/routes/*.php') as $file) {
    (require $file)($router);
}

// Find the route that matches this request's method (GET/POST/...) and URL, then run it.
$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
