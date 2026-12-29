<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

 // Support API requests without Apache rewrite rules on the intranet server.
 // Laravel still applies its normal routing, session and CSRF middleware.
 if (array_key_exists('__qflow_route', $_GET)) {
     $route = $_GET['__qflow_route'];
     if (! is_string($route) || ! preg_match('~^api/v1/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D', $route)) {
         http_response_code(404);
         exit;
     }
     unset($_GET['__qflow_route']);
     $query = http_build_query($_GET, '', '&', PHP_QUERY_RFC3986);
     $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
     $_SERVER['REQUEST_URI'] = $script.'/'.$route.($query !== '' ? '?'.$query : '');
     $_SERVER['QUERY_STRING'] = $query;
 }
define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
