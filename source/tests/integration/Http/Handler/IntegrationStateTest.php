<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http\Handler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Pidgey\Http\Handler\IntegrationDisableHandler;
use Pidgey\Http\Handler\IntegrationEnableHandler;
use Pidgey\Http\Handler\IntegrationStateHandler;
use Pidgey\Http\OperatorLog;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Tests\Support\SmtpConnectionEndpointTestCase;

/**
 * `POST /integrations/:id/enable.json` and `…/disable.json` through the real routes.
 */
#[CoversClass(IntegrationEnableHandler::class)]
#[CoversClass(IntegrationDisableHandler::class)]
#[CoversClass(IntegrationStateHandler::class)]
#[CoversClass(IntegrationRepository::class)]
final class IntegrationStateTest extends SmtpConnectionEndpointTestCase
{
    /**
     * @return array<string, array{string, boolean, string}>
     */
    public static function actions(): array
    {
        return [
            'enable' => ['enable', true, OperatorLog::INTEGRATION_ENABLE],
            'disable' => ['disable', false, OperatorLog::INTEGRATION_DISABLE],
        ];
    }

    #[DataProvider('actions')]
    public function testSetsTheFlagIdempotentlyAndLogsEveryCall(string $action, bool $enabled, string $logged): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId, enabled: !$enabled);
        $other = $this->fixtures->integration($user->organizationId, enabled: !$enabled);
        $active = $this->fixtures->smtpConnection(active: true, integrationId: $id);

        foreach ([1, 2] as $call) {
            $response = $this->send($user, 'POST', "/integrations/{$id}/{$action}.json", ['enabled' => !$enabled]);

            $this->assertSame(200, $response->status(), "call {$call}: " . $response->body());
            $item = self::json($response)['integration'];
            $this->assertSame(
                [$id, $enabled, $active],
                [$item['id'], $item['enabled'], $item['activeSmtpConnectionId']],
            );
        }

        $this->assertSame((string) (int) !$enabled, (string) $this->row('integrations', 'id', $other)['enabled']);
        $this->assertSame([$active], $this->activeIds($user->organizationId));
        $line = [$logged, ['userId' => $user->id, 'organizationId' => $user->organizationId, 'connectionId' => $id]];
        $this->assertSame([$line, $line], $this->operatorLines());
    }

    public function testTheTestEmailWorksOnADisabledIntegrationsConnection(): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId, enabled: false);
        $connection = $this->fixtures->smtpConnection(port: 1, integrationId: $id);

        $response = $this->send($user, 'POST', "/smtp-connections/{$connection}/test.json");

        // The connection is found and dialled: the answer is about the server, not the flag.
        $this->assertSame('SMTP_CONNECTION_FAILED', self::json($response)['error']['code'], $response->body());
    }
}
