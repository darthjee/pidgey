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
use Pidgey\Repository\SmtpConnectionRepository;
use Pidgey\Tests\Support\SendableConnectionTestCase;

/**
 * `findSendableForToken()` with an integration slug narrowing the candidates.
 */
#[CoversClass(SmtpConnectionRepository::class)]
#[UsesClass(SmtpConnection::class)]
#[UsesClass(Row::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
final class SmtpConnectionSendableSlugTest extends SendableConnectionTestCase
{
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
}
