<?php

declare(strict_types=1);

namespace Pidgey\Http;

use Closure;
use InvalidArgumentException;
use Pidgey\Auth\AuthenticatedApiToken;
use Pidgey\Container;
use Pidgey\Http\Handler\SendMessageHandler;
use Pidgey\Infra\ConfigValidator;
use Pidgey\Infra\LoggerFactory;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Dispatches one request: route match, handler and middlewares, with every error formatted.
 *
 * Each handle() call creates one fresh Container and builds the handler and the middlewares
 * through a HandlerFactory over it. The container is lazy, so a route that needs no service
 * (e.g. /health.json or the static files) opens no database connection.
 *
 * The CORS step answers preflights before routing and adds its headers to every final response,
 * errors included.
 *
 * A `POST /v1/messages` request also gets its `send-request` line (SendRequestLog), written here
 * so that rejected authentication and unexpected errors are included. A generic request log is
 * not built.
 */
final class FrontController
{
    private const ROUTES_FILE = __DIR__ . '/../../config/routes.php';

    private readonly Closure $containerFactory;

    private readonly Cors $cors;

    /**
     * Builds the front controller.
     *
     * @param Router         $router           Routes to dispatch to.
     * @param ErrorFormatter $errorFormatter   Turns any error into the JSON error envelope.
     * @param Closure|null   $containerFactory Closure(): Container, called once per request;
     *                                         defaults to `new Container()`.
     * @param Cors|null      $cors             CORS step; defaults to `new Cors()` (origins from env).
     */
    public function __construct(
        private readonly Router $router,
        private readonly ErrorFormatter $errorFormatter = new ErrorFormatter(),
        ?Closure $containerFactory = null,
        ?Cors $cors = null,
    ) {
        $this->containerFactory = $containerFactory ?? static fn (): Container => new Container();
        $this->cors = $cors ?? new Cors();
    }

    /**
     * Production entry point: builds the boot logger, validates the configuration, builds the
     * Request and the Router, dispatches, then sends the response.
     *
     * The boot logger is built first, from `LOG_LEVEL`; an invalid level falls back to
     * `LoggerFactory::DEFAULT_LEVEL`, so the validation failure can still be logged. The same
     * logger is shared with the ErrorFormatter and with every Container of the request.
     *
     * An invalid configuration is logged (failure names only, never values) and answered with
     * the 500 INTERNAL_ERROR envelope.
     *
     * @param Closure|null $validator Closure(): list<string>, returns the configuration failures;
     *                                defaults to ConfigValidator::validate().
     *
     * @return void
     */
    public static function run(?Closure $validator = null): void
    {
        $logger = self::bootLogger();
        $errorFormatter = new ErrorFormatter(logger: $logger);
        $validator ??= static fn (): array => (new ConfigValidator())->validate();

        try {
            self::assertValidConfiguration($validator);
            $request = new Request();
            $controller = new self(
                self::loadRouter(self::ROUTES_FILE),
                $errorFormatter,
                static fn (): Container => new Container(logger: $logger),
            );
            $response = $controller->handle($request);
        } catch (Throwable $error) {
            $response = $errorFormatter->format($error);
        }

        (new ResponseSender())->send($response);
    }

    /**
     * Dispatches the request and returns the final response; produces no output.
     *
     * A CORS preflight is answered before routing. No match answers 404 "Cannot <METHOD> <path>".
     * Any Throwable becomes the error envelope. The CORS headers are added to the final response.
     *
     * @param Request $request The request to dispatch.
     *
     * @return Response
     */
    public function handle(Request $request): Response
    {
        $dispatched = [];

        try {
            $response = $this->cors->preflight($request) ?? $this->dispatch($request, $dispatched);
        } catch (Throwable $error) {
            $response = $this->errorFormatter->format($error);
        }

        $response = $this->cors->addHeaders($request, $response);
        $this->logSendRequest($request, $response, $dispatched);

        return $response;
    }

    /**
     * Routes the request and runs the matched handler with its middlewares.
     *
     * @param Request              $request    The request to dispatch.
     * @param array<string, mixed> $dispatched Filled as the dispatch goes, so it survives a throw:
     *                                         `match` (RouteMatch), `container` (Container) and
     *                                         `processing` (ProcessingRequest).
     *
     * @return Response
     *
     * @throws NotFoundException When no route matches.
     */
    private function dispatch(Request $request, array &$dispatched): Response
    {
        $match = $this->router->match($request);

        if ($match === null) {
            throw new NotFoundException('Cannot ' . $request->method() . ' ' . $request->path());
        }

        $dispatched['match'] = $match;
        $dispatched['container'] = $container = ($this->containerFactory)();
        $dispatched['processing'] = $processing = new ProcessingRequest($request, $match->params);
        $factory = new HandlerFactory($container);
        $handler = $factory->handler($match->handlerClass);
        $middlewares = $factory->middlewares([...$this->router->globalMiddlewares(), ...$match->middlewares]);

        return $handler->handle($processing, $middlewares);
    }

    /**
     * Writes the `send-request` line when the request was dispatched to the send handler.
     *
     * @param Request              $request    The request.
     * @param Response             $response   The final response.
     * @param array<string, mixed> $dispatched What dispatch() filled.
     *
     * @return void
     */
    private function logSendRequest(Request $request, Response $response, array $dispatched): void
    {
        if (
            !isset($dispatched['processing'])
            || $dispatched['match']->handlerClass !== SendMessageHandler::class
        ) {
            return;
        }

        try {
            $log = new SendRequestLog($dispatched['container']->logger());
            $log->record($request, $response, $dispatched['processing']->attached(AuthenticatedApiToken::class));
        } catch (Throwable) {
            // Getting the logger must not affect the response either.
        }
    }

    /**
     * Builds the application logger from `LOG_LEVEL`, falling back to the default level when the
     * value is invalid (the configuration validation reports it).
     *
     * @return LoggerInterface
     */
    private static function bootLogger(): LoggerInterface
    {
        try {
            return LoggerFactory::fromEnv();
        } catch (InvalidArgumentException) {
            return LoggerFactory::create(LoggerFactory::DEFAULT_LEVEL);
        }
    }

    /**
     * Throws when the configuration validation reports any failure.
     *
     * @param Closure $validator Closure(): list<string>, returns the configuration failures.
     *
     * @return void
     *
     * @throws RuntimeException When the configuration is invalid; the message lists the failure names.
     */
    private static function assertValidConfiguration(Closure $validator): void
    {
        $failures = $validator();

        if ($failures !== []) {
            throw new RuntimeException('Invalid configuration: ' . implode(', ', $failures));
        }
    }

    /**
     * Loads the Router returned by a route file, in a scope of its own.
     *
     * @param string $file Path of the route file.
     *
     * @return Router
     */
    private static function loadRouter(string $file): Router
    {
        return require $file;
    }
}
