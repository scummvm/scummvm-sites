<?php

use League\Container\Container;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface as ResponseFactory;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as ServerRequest;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Interfaces\RouteParserInterface as RouteParser;

return function (Container $container) {
    $container->addShared(Container::class, $container);
    $container->addShared('controller', \ScummVM\Cloud\Controller::class)
        ->addArgument(Container::class)
        ->AddArgument(RouteParser::class);

    // view renderer
    $container->addShared('renderer', function () use ($container) {
        $settings = $container->get('settings')['renderer'];
        return new \Slim\Views\PhpRenderer($settings['template_path']);
    });

    // monolog
    $container->addShared('logger', function () use ($container) {
        $settings = $container->get('settings')['logger'];
        $logger = new \Monolog\Logger($settings['name']);
        $logger->pushProcessor(new \Monolog\Processor\UidProcessor());
        $logger->pushHandler(new \Monolog\Handler\StreamHandler($settings['path'], $settings['level']));
        return $logger;
    });

    // redis
    $container->addShared(\Predis\Client::class, function () use ($container) {
        $settings = $container->get('settings')['redis'];
        return new \Predis\Client($settings);
    });

    $container->addShared(ResponseFactory::class, HttpFactory::class);

    // rate limit
    $container->addShared('rate-limit-strategy', function () use ($container) {
        return new \RateLimit\PredisRateLimiter(
            RateLimit\Rate::perHour(100),
            $container->get(\Predis\Client::class),
            'cloud:rate_limit:'
        );
    });
    $container->addShared('rate-limit-handler', function () use ($container) {
        $responseFactory = $container->get(ResponseFactory::class);
        return new class ($responseFactory) implements RequestHandlerInterface {
            public function __construct(private ResponseFactory $responseFactory)
            {
            }

            public function handle(ServerRequest $request): Response
            {
                $response = $this->responseFactory->createResponse();
                    $response->getBody()->write(json_encode([
                        'message' => 'API rate limit exceeded',
                    ], JSON_THROW_ON_ERROR));
                return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(429);
            }
        };
    });
    $container->addShared('rate-limit', function () use ($container) {
        return new \RateLimit\Middleware\RateLimitMiddleware(
            $container->get('rate-limit-strategy'),
            'cloud',
            new \RateLimit\Middleware\ResolveIpAddressAsUserIdentity(),
            $container->get('rate-limit-handler')
        );
    });
};

// vim: expandtab tabstop=4 shiftwidth=4 softtabstop=4
