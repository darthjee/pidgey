<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pidgey\Auth\AdminCheck;
use Pidgey\Auth\ApiTokenAuth;
use Pidgey\Auth\Gate;
use Pidgey\Auth\RequireSendScope;
use Pidgey\Container;
use Pidgey\Http\Handler\ApiTokenHandler;
use Pidgey\Http\Handler\ApiTokensHandler;
use Pidgey\Http\Handler\IntegrationDisableHandler;
use Pidgey\Http\Handler\IntegrationEnableHandler;
use Pidgey\Http\Handler\IntegrationHandler;
use Pidgey\Http\Handler\IntegrationsHandler;
use Pidgey\Http\Handler\SmtpConnectionsHandler;
use Pidgey\Http\HandlerFactory;
use Pidgey\Http\Middleware;
use Pidgey\Http\RequestHandler;
use Pidgey\Http\Router;

/**
 * Builds every routed handler and middleware with the real test container
 * (request-handler/handlers.md#testing): catches a missing build() override and a non-middleware class.
 */
#[CoversNothing]
final class HandlerFactoryRoutesTest extends TestCase
{
    /**
     * @return array<string, array{string, list<string>}> Route name => [handler class, global then route middlewares].
     */
    public static function routedClasses(): array
    {
        /** @var Router $router */
        $router = require __DIR__ . '/../../../config/routes.php';
        $global = $router->globalMiddlewares();
        $cases = [];

        foreach ($router->routes() as $route) {
            $cases[$route->method() . ' ' . $route->pattern()] = [
                $route->handlerClass(),
                [...$global, ...$route->middlewares()],
            ];
        }

        $fallback = $router->fallbackHandlerClass();

        if ($fallback !== null) {
            $cases['GET fallback'] = [$fallback, $global];
        }

        return $cases;
    }

    /**
     * @param list<string> $middlewareClasses
     */
    #[DataProvider('routedClasses')]
    public function testBuildsTheHandlerAndMiddlewaresOfEveryRoute(string $handlerClass, array $middlewareClasses): void
    {
        $factory = new HandlerFactory(new Container());

        $handler = $factory->handler($handlerClass);
        $middlewares = $factory->middlewares($middlewareClasses);

        $this->assertInstanceOf($handlerClass, $handler);
        $this->assertInstanceOf(RequestHandler::class, $handler);
        $this->assertSame($middlewareClasses, array_map(static fn (Middleware $m): string => $m::class, $middlewares));
    }

    public function testIntegrationRoutesResolveToTheirHandlers(): void
    {
        /** @var Router $router */
        $router = require __DIR__ . '/../../../config/routes.php';
        $handlers = [];

        foreach ($router->routes() as $route) {
            if (str_starts_with($route->pattern(), '/integrations')) {
                $handlers[$route->method() . ' ' . $route->pattern()] = $route->handlerClass();
            }
        }

        $this->assertSame(
            [
                'GET /integrations.json' => IntegrationsHandler::class,
                'POST /integrations.json' => IntegrationsHandler::class,
                'GET /integrations/:id.json' => IntegrationHandler::class,
                'PATCH /integrations/:id.json' => IntegrationHandler::class,
                'DELETE /integrations/:id.json' => IntegrationHandler::class,
                'POST /integrations/:id/enable.json' => IntegrationEnableHandler::class,
                'POST /integrations/:id/disable.json' => IntegrationDisableHandler::class,
                'GET /integrations/:integrationId/smtp-connections.json' => SmtpConnectionsHandler::class,
                'POST /integrations/:integrationId/smtp-connections.json' => SmtpConnectionsHandler::class,
            ],
            $handlers,
        );
    }

    public function testApiTokenRoutesResolveToTheirHandlers(): void
    {
        /** @var Router $router */
        $router = require __DIR__ . '/../../../config/routes.php';
        $handlers = [];

        foreach ($router->routes() as $route) {
            if (str_starts_with($route->pattern(), '/api-tokens')) {
                $handlers[$route->method() . ' ' . $route->pattern()] = $route->handlerClass();
            }
        }

        $this->assertSame(
            [
                'GET /api-tokens.json' => ApiTokensHandler::class,
                'POST /api-tokens.json' => ApiTokensHandler::class,
                'DELETE /api-tokens/:id.json' => ApiTokenHandler::class,
            ],
            $handlers,
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function authMiddlewares(): array
    {
        return [
            'Gate' => [Gate::class],
            'AdminCheck' => [AdminCheck::class],
            'ApiTokenAuth' => [ApiTokenAuth::class],
            'RequireSendScope' => [RequireSendScope::class],
        ];
    }

    #[DataProvider('authMiddlewares')]
    public function testBuildsTheAuthMiddlewaresWithTheRealContainer(string $class): void
    {
        [$middleware] = (new HandlerFactory(new Container()))->middlewares([$class]);

        $this->assertInstanceOf($class, $middleware);
    }
}
