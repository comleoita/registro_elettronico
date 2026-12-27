<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Prima installazione: senza configurazione si apre la procedura guidata, che alla fine cancella la propria cartella.
if (! is_file(__DIR__.'/../.env') && ! getenv('APP_KEY') && is_file(__DIR__.'/install/index.php')) {
    header('Location: '.rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\').'/install/', true, 302);
    exit;
}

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
