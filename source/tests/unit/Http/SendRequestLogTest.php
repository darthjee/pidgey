<?php

declare(strict_types=1);

namespace Pidgey\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Pidgey\Auth\AuthenticatedApiToken;
use Pidgey\Http\ClientIdentity;
use Pidgey\Http\Request;
use Pidgey\Http\Response;
use Pidgey\Http\SendRequestLog;
use Pidgey\Tests\Support\CapturedLog;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(SendRequestLog::class)]
#[UsesClass(AuthenticatedApiToken::class)]
#[UsesClass(ClientIdentity::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
final class SendRequestLogTest extends TestCase
{
    public function testWritesEveryKeyInOrder(): void
    {
        $log = new CapturedLog();

        (new SendRequestLog($log->logger()))->record(
            self::request('pidgey-client-node/0.3.0'),
            new Response('{"error":{"code":"NO_SMTP_CONNECTION"}}', 409),
            new AuthenticatedApiToken(2, 1, ['send']),
        );

        $this->assertSame(
            ['pidgey.INFO: send-request {"client":"node","clientVersion":"0.3.0",'
                . '"userAgent":"pidgey-client-node/0.3.0","status":409,"code":"NO_SMTP_CONNECTION",'
                . '"organizationId":1,"apiTokenId":2} []'],
            $log->lines(),
        );
    }

    #[DataProvider('codes')]
    public function testReadsTheCodeOnlyFromAnErrorBody(int $status, string $body, ?string $code): void
    {
        $log = new CapturedLog();

        (new SendRequestLog($log->logger()))->record(
            new Request(['headers' => []]),
            new Response($body, $status),
            null,
        );

        $this->assertSame(
            [
                'client' => 'other',
                'clientVersion' => 'unknown',
                'userAgent' => null,
                'status' => $status,
                'code' => $code,
                'organizationId' => null,
                'apiTokenId' => null,
            ],
            $log->records()[0]->context,
        );
    }

    /**
     * @return array<string, array{int, string, ?string}>
     */
    public static function codes(): array
    {
        return [
            'success' => [200, '{"error":{"code":"IGNORED"}}', null],
            'error' => [400, '{"error":{"code":"BAD_REQUEST"}}', 'BAD_REQUEST'],
            'not JSON' => [500, 'oops', null],
            'no error' => [500, '{}', null],
            'error is a string' => [500, '{"error":"oops"}', null],
            'code is not a string' => [500, '{"error":{"code":7}}', null],
        ];
    }

    public function testSwallowsAFailingLogger(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->willThrowException(new RuntimeException('disk full'));

        (new SendRequestLog($logger))->record(self::request('node'), new Response(), null);
    }

    private static function request(string $userAgent): Request
    {
        return new Request(['headers' => ['User-Agent' => $userAgent]]);
    }
}
