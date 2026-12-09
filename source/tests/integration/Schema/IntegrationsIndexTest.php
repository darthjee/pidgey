<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Schema;

use PDOException;
use PHPUnit\Framework\Attributes\CoversNothing;
use Pidgey\Tests\Support\RepositoryTestCase;

/**
 * The `active_integration_id` unique index. The organization-level index still applies, so the
 * connections here belong to different organizations (a state the application never writes) to
 * reach the integration index alone.
 */
#[CoversNothing]
final class IntegrationsIndexTest extends RepositoryTestCase
{
    public function testASecondActiveConnectionInOneIntegrationIsRejected(): void
    {
        $integrationId = $this->fixtures->integration();
        $this->place($this->fixtures->smtpConnection(active: true), $integrationId);
        $second = $this->fixtures->smtpConnection(active: true);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('uq_smtp_connections_active_integration_id');

        $this->place($second, $integrationId);
    }

    public function testInactiveConnectionsShareAnIntegration(): void
    {
        $integrationId = $this->fixtures->integration();

        foreach ([true, false, false] as $active) {
            $this->place($this->fixtures->smtpConnection(active: $active), $integrationId);
        }

        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM smtp_connections WHERE integration_id = :id',
        );
        $statement->execute(['id' => $integrationId]);
        $this->assertSame(3, $statement->fetchColumn());
    }

    private function place(int $connectionId, int $integrationId): void
    {
        $this->pdo->prepare('UPDATE smtp_connections SET integration_id = :integration_id WHERE id = :id')
            ->execute(['integration_id' => $integrationId, 'id' => $connectionId]);
    }
}
