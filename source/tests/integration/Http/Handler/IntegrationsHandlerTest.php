<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http\Handler;

use PHPUnit\Framework\Attributes\CoversClass;
use Pidgey\Http\Handler\IntegrationsHandler;
use Pidgey\Http\IntegrationPayload;
use Pidgey\Model\IntegrationOverview;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Tests\Support\SmtpConnectionEndpointTestCase;

/**
 * `GET /integrations.json` through the real routes.
 */
#[CoversClass(IntegrationsHandler::class)]
#[CoversClass(IntegrationPayload::class)]
#[CoversClass(IntegrationOverview::class)]
#[CoversClass(IntegrationRepository::class)]
final class IntegrationsHandlerTest extends SmtpConnectionEndpointTestCase
{
    private const PATH = '/integrations.json';

    public function testAnEmptyListAnswersAnEmptyArray(): void
    {
        $response = $this->send($this->account(), 'GET', self::PATH);

        $this->assertSame(200, $response->status());
        $this->assertSame('{"integrations":[]}', $response->body());
    }

    public function testListsOwnIntegrationsInIdOrderWithTheirActiveConnection(): void
    {
        $user = $this->account();
        $first = $this->fixtures->integration($user->organizationId, 'default', 'Default');
        $second = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices', false);
        $this->fixtures->integration(slug: 'foreign');
        $this->connectionIn($user->organizationId, $first, false);
        $active = $this->connectionIn($user->organizationId, $first, true);
        $this->pdo->prepare(
            "UPDATE integrations SET created_at = '2026-10-17 11:00:00', updated_at = '2026-10-20 09:30:00' "
            . 'WHERE organization_id = ?',
        )->execute([$user->organizationId]);

        $response = $this->send($user, 'GET', self::PATH);

        $this->assertSame(200, $response->status(), $response->body());
        $dates = ['createdAt' => '2026-10-17T11:00:00.000Z', 'updatedAt' => '2026-10-20T09:30:00.000Z'];
        $this->assertSame(
            [
                'integrations' => [
                    [
                        'id' => $first,
                        'slug' => 'default',
                        'name' => 'Default',
                        'enabled' => true,
                        'activeSmtpConnectionId' => $active,
                        ...$dates,
                    ],
                    [
                        'id' => $second,
                        'slug' => 'invoices',
                        'name' => 'Invoices',
                        'enabled' => false,
                        'activeSmtpConnectionId' => null,
                        ...$dates,
                    ],
                ],
            ],
            self::json($response),
        );
        $this->assertSame([], $this->operatorLines());
    }

    public function testAnonymousRequestsAreRejected(): void
    {
        $this->assertSame(401, $this->send(null, 'GET', self::PATH)->status());
    }

    private function connectionIn(int $organizationId, int $integrationId, bool $active): int
    {
        $id = $this->fixtures->smtpConnection(organizationId: $organizationId, active: $active);
        $this->pdo->prepare('UPDATE smtp_connections SET integration_id = ? WHERE id = ?')
            ->execute([$integrationId, $id]);

        return $id;
    }
}
