<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http\Handler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Pidgey\Http\Handler\SendMessageHandler;
use Pidgey\Tests\Support\SendMessageEndpointTestCase;

/**
 * `POST /v1/messages`: which connection the token's integration links resolve to, and the `409`
 * answered when they resolve to none.
 */
#[CoversClass(SendMessageHandler::class)]
final class SendMessageResolutionTest extends SendMessageEndpointTestCase
{
    public function testItSendsThroughTheLinkedIntegrationEvenWhenAnotherHasALowerId(): void
    {
        $account = $this->account(connected: false);
        $linked = $this->fixtures->integration($account['organizationId']);
        $this->link($account['tokenId'], $linked);
        $this->unlinkAll($account['tokenId'], except: $linked);
        $this->connectionFrom('unlinked@pidgey.test', $account['organizationId'], $this->integrationOf(
            $account['organizationId'],
        ));
        $this->connectionFrom('linked@pidgey.test', $this->fixtures->organization(), $linked);

        $response = $this->post($account['token']);

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(['linked@pidgey.test'], $this->senders());
    }

    public function testWithTwoCandidatesTheLowestIntegrationIdIsUsed(): void
    {
        $account = $this->account(connected: false);
        $higher = $this->fixtures->integration($account['organizationId']);
        $this->link($account['tokenId'], $higher);
        $this->connectionFrom('higher@pidgey.test', $this->fixtures->organization(), $higher);
        $this->connectionFrom('lower@pidgey.test', $account['organizationId'], $this->integrationOf(
            $account['organizationId'],
        ));

        $response = $this->post($account['token']);

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(['lower@pidgey.test'], $this->senders());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function causesOfNoCandidate(): array
    {
        return [
            'every linked integration disabled' => ['disabled'],
            'no linked integration with an active connection' => ['inactive'],
            'one disabled, one without an active connection' => ['mixed'],
            'no links' => ['unlinked'],
            'only an unlinked usable integration' => ['elsewhere'],
            'a link to another organization' => ['foreign'],
        ];
    }

    #[DataProvider('causesOfNoCandidate')]
    public function testWithoutACandidateItAnswers409AndStoresNothing(string $cause): void
    {
        $account = $this->account(connected: false);
        $this->arrange($cause, $account['organizationId'], $account['tokenId']);

        $plain = $this->post($account['token']);
        $keyed = $this->post($account['token'], headers: ['Idempotency-Key' => 'key-0001']);

        foreach ([$plain, $keyed] as $response) {
            $this->assertError(
                $response,
                409,
                'NO_SMTP_CONNECTION',
                'No SMTP connection is available for this API token',
            );
        }

        $this->assertSame([], $this->keyRows());
        $this->assertSame([], $this->attempts());
        $this->assertSame(0, $this->sentCount());
    }

    public function testATokenWithoutLinksOrTheSendScopeStillAnswers403(): void
    {
        $account = $this->account(scopes: []);
        $this->unlinkAll($account['tokenId']);

        $this->assertError($this->post($account['token']), 403, 'FORBIDDEN');
    }

    public function testATokenWithoutLinksOrAnApprovedUserStillAnswers401(): void
    {
        $account = $this->account();
        $this->unlinkAll($account['tokenId']);
        $this->pdo->exec("UPDATE users SET status = 'denied' WHERE organization_id = " . $account['organizationId']);

        $this->assertError($this->post($account['token']), 401, 'UNAUTHORIZED');
    }

    /**
     * Sets up an account without a usable connection for one of causesOfNoCandidate().
     */
    private function arrange(string $cause, int $organizationId, int $tokenId): void
    {
        $default = $this->integrationOf($organizationId);

        if ($cause === 'disabled' || $cause === 'mixed') {
            $this->connectionFrom('disabled@pidgey.test', $organizationId, $default);
            $this->pdo->exec('UPDATE integrations SET enabled = FALSE WHERE id = ' . $default);
        }

        if ($cause === 'mixed') {
            $this->link($tokenId, $this->fixtures->integration($organizationId));
        }

        if ($cause === 'inactive') {
            $this->fixtures->smtpConnection(organizationId: $organizationId, integrationId: $default);
        }

        if ($cause === 'unlinked') {
            $this->unlinkAll($tokenId);
            $this->connectionFrom('unlinked@pidgey.test', $organizationId, $default);
        }

        if ($cause === 'elsewhere') {
            $other = $this->fixtures->integration($organizationId);
            $this->connectionFrom('elsewhere@pidgey.test', $organizationId, $other);
        }

        if ($cause === 'foreign') {
            $foreignOrganization = $this->fixtures->organization();
            $foreign = $this->fixtures->integration($foreignOrganization);
            $this->link($tokenId, $foreign);
            $this->connectionFrom('foreign@pidgey.test', $foreignOrganization, $foreign);
        }
    }

    private function link(int $tokenId, int $integrationId): void
    {
        $this->fixtures->apiTokenIntegration($tokenId, $integrationId);
    }

    private function unlinkAll(int $tokenId, int $except = 0): void
    {
        $this->pdo->prepare('DELETE FROM api_token_integrations WHERE api_token_id = ? AND integration_id <> ?')
            ->execute([$tokenId, $except]);
    }

    /**
     * Inserts an active connection of an integration to the plain Mailpit, told apart by its
     * sender address.
     *
     * The schema still allows one active connection per `smtp_connections.organization_id`, so a
     * second one of the same organization's integrations is stored under a throwaway
     * organization; resolution takes the organization from the integration.
     */
    private function connectionFrom(string $fromAddress, int $organizationId, int $integrationId): void
    {
        $this->fixtures->smtpConnection(
            organizationId: $organizationId,
            host: $this->mailpit->host(),
            port: $this->mailpit->smtpPort(),
            fromAddress: $fromAddress,
            active: true,
            integrationId: $integrationId,
        );
    }

    /**
     * @return list<string> The sender address of every message Mailpit received.
     */
    private function senders(): array
    {
        return array_map(
            static fn (array $message): string => $message['From']['Address'],
            $this->mailpit->messages(),
        );
    }
}
