<?php // phpcs:ignore PSR1.Files.SideEffects.FoundWithSymbols -- Script directly executed

use League\Container\Container;
use Slim\Factory\AppFactory;
use Slim\Interfaces\RouteParserInterface as RouteParser;

/*
 * Development only
 * Don't re-route static file requests to index.php
 *
 * When DEV_SERVER is true, extra diagnostics are available
 * It's true when running using PHP built-in server or
 * if the DEV_SERVER environment variable is set to 1
 */
if (
    isset($_SERVER['SERVER_SOFTWARE']) &&
    \preg_match("/PHP[ \/][\d\.]+ \(?Development Server\)?/", $_SERVER['SERVER_SOFTWARE'])
) {
    if (\is_file(__DIR__ . '/' . strtok($_SERVER["REQUEST_URI"], '?'))) {
        return false;
    }
    define('DEV_SERVER', true);
} elseif (getenv('DEV_SERVER') === "1") {
    define('DEV_SERVER', true);
} else {
    define('DEV_SERVER', false);
}

// Fake HTTPS when in development
if (getenv('DEV_HTTPS') === "1") {
    $_SERVER['HTTPS'] = 'on';
}

require __DIR__ . '/../vendor/autoload.php';

session_start();

// Setup the dependencies
$container = new Container();
AppFactory::setContainer($container);

$settings = require __DIR__ . '/../src/settings.php';
$settings($container);

// Set up dependencies
$dependencies = require __DIR__ . '/../src/dependencies.php';
$dependencies($container);

// Instantiate the app
$app = AppFactory::create();

// Feed Slim route parser for Controller
$container->addShared(RouteParser::class, $app->getRouteCollector()->getRouteParser());

$app->addRoutingMiddleware();

// Register middleware
$app->add('rate-limit');

$errorMiddleware = $app->addErrorMiddleware(DEV_SERVER, true, true, $container->get('logger'));

// Register routes
$routes = require __DIR__ . '/../src/routes.php';
$routes($app);

// Run app
$app->run();

// vim: expandtab tabstop=4 shiftwidth=4 softtabstop=4
