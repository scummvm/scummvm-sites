<?php

namespace Tests;

use GuzzleHttp\Psr7\ServerRequest as GuzzleRequest;
use League\Container\Container;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Interfaces\RouteParserInterface as RouteParser;

/**
 * This is an example class that shows how you could set up a method that
 * runs the application. Note that it doesn't cover all use-cases and is
 * tuned to the specifics of this skeleton app, so if your needs are
 * different, you'll need to change it.
 */
class BaseTestCase extends TestCase
{
    /**
     * Use middleware when running application?
     *
     * @var bool
     */
    protected $withMiddleware = true;


    /**
     * @return App<ContainerInterface>
     * @throws \Exception
     */
    protected function getAppInstance(): App
    {
        // Setup the dependencies
        $container = new Container();
        AppFactory::setContainer($container);

        $settings = require __DIR__ . '/../src/settings.php';
        $settings($container);

        // Set up dependencies
        $dependencies = require __DIR__ . '/../src/dependencies.php';
        $dependencies($container);

        // Overwrite rate-limit-strategy
        $container->addShared('rate-limit-strategy', function () {
            return new \RateLimit\InMemoryRateLimiter(
                \RateLimit\Rate::perHour(5)
            );
        }, true);

        // Instantiate the app
        /** @var App<ContainerInterface> */
        $app = AppFactory::create();

        // Feed Slim route parser for Controller
        $container->addShared(RouteParser::class, $app->getRouteCollector()->getRouteParser());

        $app->addRoutingMiddleware();

        // Register middleware
        if ($this->withMiddleware) {
            $app->add('rate-limit');
        }

        $errorMiddleware = $app->addErrorMiddleware(true, true, true, $container->get('logger'));

        // Register routes
        $routes = require __DIR__ . '/../src/routes.php';
        $routes($app);

        return $app;
    }

    /**
     * @param string $method
     * @param string $path
     * @param array<string, string>  $headers
     * @param array<string, string>  $cookies
     * @param array<string, string>  $serverParams
     * @return Request
     */
    protected function createRequest(
        string $method,
        string $path,
        ?string $data = null,
        array $headers = [],
        array $cookies = [],
        array $serverParams = []
    ): Request {
        $req = new GuzzleRequest($method, $path, $headers, $data, '1.1', $serverParams);
        $req = $req->withCookieParams($cookies);
        return $req;
    }
}
