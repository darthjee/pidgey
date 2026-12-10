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
use Pidgey\Tests\Support\SendableConnectionTestCase;

/**
 * `findSendableForToken()`: which connection a send authenticated by one API token uses.
 */
#[CoversClass(SmtpConnectionRepository::class)]
#[UsesClass(SmtpConnection::class)]
#[UsesClass(Row::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
final class SmtpConnectionRepositorySendableTest extends SendableConnectionTestCase
{
    public function testReturnsTheActiveConnectionOfALinkedEnabledIntegration(): void
    {
        $username = 'user-' . bin2hex(random_bytes(4));
        $password = random_bytes(16);
        $integrationId = $this->linkedIntegration();
        $this->fixtures->smtpConnection(organizationId: $this->organizationId, integrationId: $integrationId);
        $activeId = $this->fixtures->smtpConnection(
            organizationId: $this->organizationId,
            host: 'smtp.example.org',
            port: 2525,
            encryption: 'tls',
            username: $username,
            password: $password,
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
        $this->assertSame($username, $connection->username);
        $this->assertSame($password, $connection->encryptedPassword);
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
        $this->activeConnection($higherId);
        $lowerConnectionId = $this->activeConnection($lowerId);

        $this->assertSame($lowerConnectionId, $this->resolve()?->id);
    }

    public function testNeverFollowsALinkToAnotherOrganization(): void
    {
        $foreignOrgId = $this->fixtures->organization();
        $foreignIntegrationId = $this->fixtures->integration($foreignOrgId, slug: 'foreign');
        $this->fixtures->smtpConnection(
            organizationId: $foreignOrgId,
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
        $this->fixtures->smtpConnection(organizationId: $this->organizationId, active: true, integrationId: null);

        $this->assertNull($this->resolve());
    }
}
