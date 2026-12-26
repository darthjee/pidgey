<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http;

use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Pidgey\Container;
use Pidgey\Http\ErrorFormatter;
use Pidgey\Http\FrontController;
use Pidgey\Http\Request;
use Pidgey\Http\Response;
use Pidgey\Http\SendRequestLog;
use Pidgey\Infra\LoggerFactory;
use Pidgey\Infra\PdoFactory;
use Pidgey\Smtp\HostPolicy;
use Pidgey\Smtp\HostResolver;
use Pidgey\Tests\Support\CapturedLog;
use Pidgey\Tests\Support\SendMessageEndpointTestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;

/**
 * The `send-request` line of `POST /v1/messages`, through the real routes and front controller.
 */
#[CoversClass(FrontController::class)]
#[CoversClass(SendRequestLog::class)]
final class SendRequestLogTest extends SendMessageEndpointTestCase
{
    private const AGENT = ['User-Agent' => 'pidgey-client-node/0.3.0'];

    public function testASuccessfulSendIsLoggedWithoutAnySecretOrContent(): void
    {
        $account = $this->account();

        $response = $this->post(
            $account['token'],
            ['to' => 'private@example.com', 'subject' => 'Private subject', 'text' => 'Private body'],
            self::AGENT,
        );

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame([self::line(200, null, $account)], $this->sendLines());

        $this->assertNotInSendLines($account['token'], 'private@example.com', 'Private subject', 'Private body');
    }

    public function testASendFailureIsLogged(): void
    {
        $account = $this->account(connected: false);
        $this->scriptedConnection($account['organizationId'], self::untilRecipient("550 5.1.1 Unknown\r\n"));

        $this->post($account['token'], headers: self::AGENT);

        $this->assertSame([self::line(502, 'SMTP_REJECTED', $account)], $this->sendLines());
        $this->assertNotInSendLines($account['token'], ...array_values(self::PAYLOAD));
    }

    public function testAConflictIsLogged(): void
    {
        $account = $this->account(connected: false);

        $this->post($account['token'], headers: self::AGENT);

        $this->assertSame([self::line(409, 'NO_SMTP_CONNECTION', $account)], $this->sendLines());
    }

    public function testRejectedAuthenticationIsLoggedWithoutIds(): void
    {
        $this->post('not-a-token', headers: self::AGENT);

        $this->assertSame([self::line(401, 'UNAUTHORIZED')], $this->sendLines());
        $this->log->assertNotLogged('not-a-token');
    }

    public function testAMissingScopeIsLoggedWithTheIds(): void
    {
        $account = $this->account(scopes: []);

        $this->post($account['token'], headers: self::AGENT);

        $this->assertSame([self::line(403, 'FORBIDDEN', $account)], $this->sendLines());
    }

    public function testARefusedOriginIsLoggedWithoutIds(): void
    {
        $account = $this->account();

        $this->post($account['token'], headers: [...self::AGENT, 'Origin' => 'https://evil.example']);

        $this->assertSame([self::line(403, 'FORBIDDEN')], $this->sendLines());
    }

    public function testAnUnexpectedErrorIsLogged(): void
    {
        $account = $this->account();
        $resolver = $this->createStub(HostResolver::class);
        $resolver->method('resolve')->willThrowException(new RuntimeException('resolver exploded'));

        $this->request(
            'POST',
            ['Authorization' => 'Bearer ' . $account['token'], ...self::AGENT],
            hostPolicy: new HostPolicy($resolver, true),
        );

        $this->assertSame([self::line(500, 'INTERNAL_ERROR', $account)], $this->sendLines());
    }

    public function testAnIdempotentReplayIsLoggedWithTheStoredCode(): void
    {
        $account = $this->account(connected: false);
        $this->scriptedConnection($account['organizationId'], self::untilRecipient("250-ok\r\n251 mixed\r\n"));
        $headers = [...self::AGENT, 'Idempotency-Key' => 'key-0001'];

        $this->post($account['token'], headers: $headers);
        $replay = $this->post($account['token'], headers: $headers);

        $this->assertSame('true', self::replayed($replay));
        $line = self::line(502, 'SMTP_PROTOCOL_ERROR', $account);
        $this->assertSame([$line, $line], $this->sendLines());
    }

    public function testThePythonLibraryIsLoggedWithItsVersion(): void
    {
        $account = $this->account();

        $this->post($account['token'], headers: ['User-Agent' => 'pidgey-client-python/0.2.1']);

        $context = $this->sendLines()[0];
        $this->assertSame('python', $context['client']);
        $this->assertSame('0.2.1', $context['clientVersion']);
    }

    #[DataProvider('unloggedRequests')]
    public function testOtherRequestsAreNotLogged(string $method, string $path): void
    {
        $account = $this->account();

        $this->request(
            $method,
            ['Authorization' => 'Bearer ' . $account['token'], 'Origin' => 'https://app.example'],
            path: $path,
        );

        $this->assertSame([], $this->sendLines());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unloggedRequests(): array
    {
        return [
            'preflight' => ['OPTIONS', '/v1/messages'],
            'another method' => ['GET', '/v1/messages'],
            'another path' => ['POST', '/v1/other'],
            'trailing slash' => ['POST', '/v1/messages/'],
        ];
    }

    public function testALogLevelAboveInfoSuppressesTheLine(): void
    {
        $handler = new TestHandler();

        $response = $this->send($this->account()['token'], LoggerFactory::create('warning', $handler));

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame([], $handler->getRecords());
    }

    public function testAFailingLoggerLeavesTheResponseUnchanged(): void
    {
        $account = $this->account(connected: false);
        $expected = $this->post($account['token']);
        $threw = false;
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('info')->willReturnCallback(static function (string|Stringable $message) use (&$threw): void {
            if ((string) $message === 'send-request') {
                $threw = true;

                throw new RuntimeException('logger exploded');
            }
        });

        $response = $this->send($account['token'], $logger);

        $this->assertTrue($threw);
        $this->assertSame($expected->status(), $response->status());
        $this->assertSame($expected->headers(), $response->headers());
        $this->assertSame(self::withoutTimestamp($expected), self::withoutTimestamp($response));
    }

    /**
     * Fails when a `send-request` line contains one of the values.
     */
    private function assertNotInSendLines(string ...$secrets): void
    {
        $sendLog = new CapturedLog();

        foreach ($this->sendLines() as $context) {
            $sendLog->logger()->info('send-request', $context);
        }

        foreach ($secrets as $secret) {
            $sendLog->assertNotLogged($secret);
        }
    }

    private function send(string $token, LoggerInterface $logger): Response
    {
        $controller = new FrontController(
            $this->router,
            new ErrorFormatter(logger: $this->formatterLog->logger()),
            static fn (): Container => new Container(new PdoFactory(), logger: $logger),
        );

        return $controller->handle(new Request([
            'method' => 'POST',
            'uri' => self::PATH,
            'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $token],
            'body' => json_encode(self::PAYLOAD, JSON_THROW_ON_ERROR),
        ]));
    }

    /**
     * @return list<array<string, mixed>> The context of each `send-request` line.
     */
    private function sendLines(): array
    {
        return array_values(array_map(
            static fn (LogRecord $record): array => $record->context,
            array_filter(
                $this->log->records(),
                static fn (LogRecord $record): bool => $record->message === 'send-request',
            ),
        ));
    }

    /**
     * The expected context of a line sent by the Node.js library.
     *
     * @param array{organizationId: int, tokenId: int}|null $account The authenticated token.
     *
     * @return array<string, mixed>
     */
    private static function line(int $status, ?string $code, ?array $account = null): array
    {
        return [
            'client' => 'node',
            'clientVersion' => '0.3.0',
            'userAgent' => 'pidgey-client-node/0.3.0',
            'status' => $status,
            'code' => $code,
            'organizationId' => $account['organizationId'] ?? null,
            'apiTokenId' => $account['tokenId'] ?? null,
        ];
    }
}
