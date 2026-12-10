<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\Env;
use Pidgey\Infra\PdoFactory;
use Pidgey\Model\Row;
use Pidgey\Model\SmtpConnection;
use Pidgey\Model\SmtpEncryption;
use Pidgey\Repository\SmtpConnectionRepository;
use Pidgey\Tests\Support\RepositoryTestCase;

/**
 * `findSendableForToken()`: which connection a send authenticated by one API token uses.
 */
#[CoversClass(SmtpConnectionRepository::class)]
#[UsesClass(SmtpConnection::class)]
#[UsesClass(Row::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
final class SmtpConnectionRepositorySendableTest extends RepositoryTestCase
{
    private SmtpConnectionRepository $repository;

    private int $organizationId;

    private int $tokenId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new SmtpConnectionRepository($this->pdo);
        $this->organizationId = $this->fixtures->organization();
        $this->tokenId = $this->fixtures->apiToken(organizationId: $this->organizationId);
    }

    public function testReturnsTheActiveConnectionOfALinkedEnabledIntegration(): void
    {
        $integrationId = $this->linkedIntegration();
        $this->fixtures->smtpConnection(organizationId: $this->organizationId, integrationId: $integrationId);
        $activeId = $this->fixtures->smtpConnection(
            organizationId: $this->organizationId,
            host: 'smtp.example.org',
            port: 2525,
            encryption: 'tls',
            username: 'mailer',
            password: 'stored-bytes',
            fromAddress: 'sender@example.org',
            active: true,
            integrationId: $integrationId,
        );

        $connection = $this->resolve();

        $this->assertNotNull($connection);
        $this->assertSame($activeId, $connection->id);
        $this->assertSame($this->organizationId, $connection->organizationId);
        $this->assertSame('smtp.example.org', $connection->host);
        $this->assertSame(2525, $connection->port);
        $this->assertSame(SmtpEncryption::Tls, $connection->encryption);
        $this->assertSame('mailer', $connection->username);
        $this->assertSame('stored-bytes', $connection->encryptedPassword);
        $this->assertSame('sender@example.org', $connection->fromAddress);
        $this->assertTrue($connection->active);
    }

    public function testSkipsADisabledIntegration(): void
    {
        $this->activeConnection($this->linkedIntegration(enabled: false));

        $this->assertNull($this->resolve());
    }

    public function testSkipsAnIntegrationWithoutAnActiveConnection(): void
    {
        $this->fixtures->smtpConnection(
            organizationId: $this->organizationId,
            integrationId: $this->linkedIntegration(),
        );

        $this->assertNull($this->resolve());
    }

    public function testSkipsAnUnlinkedUsableIntegration(): void
    {
        $this->activeConnection($this->fixtures->integration($this->organizationId));
        $this->linkedIntegration();

        $this->assertNull($this->resolve());
    }

    public function testTheLowestIntegrationIdWinsWhateverTheLinkOrder(): void
    {
        $lowerId = $this->fixtures->integration($this->organizationId);
        $higherId = $this->fixtures->integration($this->organizationId);
        $this->fixtures->apiTokenIntegration($this->tokenId, $higherId);
        $this->fixtures->apiTokenIntegration($this->tokenId, $lowerId);
        $this->activeConnectionBesideAnother($higherId);
        $lowerConnectionId = $this->activeConnection($lowerId);

        $this->assertSame($lowerConnectionId, $this->resolve()?->id);
    }

    public function testNeverFollowsALinkToAnotherOrganization(): void
    {
        $foreignOrganizationId = $this->fixtures->organization();
        $foreignIntegrationId = $this->fixtures->integration($foreignOrganizationId, slug: 'foreign');
        $this->fixtures->smtpConnection(
            organizationId: $foreignOrganizationId,
            active: true,
            integrationId: $foreignIntegrationId,
        );
        $this->fixtures->apiTokenIntegration($this->tokenId, $foreignIntegrationId);

        $this->assertNull($this->resolve());
        $this->assertNull($this->resolve('foreign'));
    }

    public function testReturnsNullForATokenWithoutLinks(): void
    {
        $this->activeConnection($this->fixtures->integration($this->organizationId));

        $this->assertNull($this->resolve());
    }

    public function testNeverReturnsAConnectionHeldByNoIntegration(): void
    {
        $this->linkedIntegration();
        $this->fixtures->smtpConnection(organizationId: $this->organizationId, active: true);

        $this->assertNull($this->resolve());
    }

    public function testASlugNarrowsTheCandidatesToThatIntegration(): void
    {
        $this->activeConnection($this->linkedIntegration(slug: 'first'));
        $secondConnectionId = $this->activeConnectionBesideAnother($this->linkedIntegration(slug: 'second'));

        $this->assertSame($secondConnectionId, $this->resolve('second')?->id);
        $this->assertNull($this->resolve('unknown'));
    }

    public function testASlugOfADisabledOrConnectionlessIntegrationResolvesNothing(): void
    {
        $this->activeConnection($this->linkedIntegration(slug: 'disabled', enabled: false));
        $this->linkedIntegration(slug: 'connectionless');

        $this->assertNull($this->resolve('disabled'));
        $this->assertNull($this->resolve('connectionless'));
    }

    public function testASlugNeverReachesAnUnlinkedIntegration(): void
    {
        $this->activeConnection($this->fixtures->integration($this->organizationId, slug: 'unlinked'));

        $this->assertNull($this->resolve('unlinked'));
    }

    private function resolve(?string $slug = null): ?SmtpConnection
    {
        return $this->repository->findSendableForToken($this->tokenId, $this->organizationId, $slug);
    }

    /**
     * An integration of the organization, linked to the token.
     */
    private function linkedIntegration(?string $slug = null, bool $enabled = true): int
    {
        $integrationId = $this->fixtures->integration($this->organizationId, slug: $slug, enabled: $enabled);
        $this->fixtures->apiTokenIntegration($this->tokenId, $integrationId);

        return $integrationId;
    }

    private function activeConnection(int $integrationId): int
    {
        return $this->fixtures->smtpConnection(
            organizationId: $this->organizationId,
            active: true,
            integrationId: $integrationId,
        );
    }

    /**
     * A second active connection for the organization's integrations. The schema still allows one
     * active connection per `smtp_connections.organization_id`, so the row is stored under a
     * throwaway organization; resolution takes the organization from the integration.
     */
    private function activeConnectionBesideAnother(int $integrationId): int
    {
        return $this->fixtures->smtpConnection(active: true, integrationId: $integrationId);
    }
}
