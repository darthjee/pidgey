<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Schema;

use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use Pidgey\Crypto\EncryptionKeys;
use Pidgey\Crypto\PasswordCipher;
use Pidgey\Infra\AppPath;
use Pidgey\Infra\Migrations\MigrationLoader;
use Pidgey\Tests\Support\RepositoryTestCase;

/**
 * The integrations backfill (migrations `0017`-`0019`) and its re-run (`0020`-`0022`). The test
 * database is already migrated, so rows are seeded the way the previous release writes them (no
 * `default` integration, no `integration_id`, no link) and the migration files' SQL is executed
 * again.
 */
#[CoversNothing]
final class IntegrationsBackfillTest extends RepositoryTestCase
{
    private const BACKFILL_VERSIONS = [17, 18, 19];

    private const RERUN_VERSIONS = [20, 21, 22];

    private const OLD_TIME = '2020-01-02 03:04:05';

    public function testEveryOrganizationGetsOneDefaultIntegrationHoldingItsConnectionsAndTokens(): void
    {
        $busy = $this->fixtures->organization();
        $active = $this->connection($busy, true);
        $inactive = $this->connection($busy, false);
        $token = $this->fixtures->apiToken(organizationId: $busy);
        $revoked = $this->fixtures->apiToken(organizationId: $busy, revokedAt: self::OLD_TIME);
        $other = $this->fixtures->organization();
        $otherActive = $this->connection($other, true);
        $otherToken = $this->fixtures->apiToken(organizationId: $other);
        $empty = $this->fixtures->organization();

        $this->backfill();

        foreach ([$busy, $other, $empty] as $organizationId) {
            $this->assertSame(
                [['slug' => 'default', 'name' => 'Default', 'enabled' => 1]],
                $this->integrations($organizationId),
            );
        }

        $this->assertMoved($busy, $active, true);
        $this->assertMoved($busy, $inactive, false);
        $this->assertMoved($other, $otherActive, true);
        $this->assertSame([$this->defaultId($busy)], $this->links($token));
        $this->assertSame([$this->defaultId($busy)], $this->links($revoked));
        $this->assertSame([$this->defaultId($other)], $this->links($otherToken));
    }

    public function testASecondRunPicksUpNewerRowsWithoutDuplicating(): void
    {
        $organizationId = $this->fixtures->organization();
        $connection = $this->connection($organizationId, true);
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $this->backfill();
        $integrationId = $this->defaultId($organizationId);

        $newConnection = $this->connection($organizationId, false);
        $newToken = $this->fixtures->apiToken(organizationId: $organizationId);
        $newOrganization = $this->fixtures->organization();
        $newOrganizationToken = $this->fixtures->apiToken(organizationId: $newOrganization);

        $this->backfill();

        $this->assertCount(1, $this->integrations($organizationId));
        $this->assertCount(1, $this->integrations($newOrganization));
        $this->assertSame($integrationId, $this->defaultId($organizationId));
        $this->assertMoved($organizationId, $connection, true);
        $this->assertMoved($organizationId, $newConnection, false);
        $this->assertSame([$integrationId], $this->links($token));
        $this->assertSame([$integrationId], $this->links($newToken));
        $this->assertSame([$this->defaultId($newOrganization)], $this->links($newOrganizationToken));
    }

    public function testAnExistingDefaultIntegrationIsReused(): void
    {
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId, 'default', 'Renamed', false);
        $connection = $this->connection($organizationId, true);

        $this->backfill();

        $this->assertSame(
            [['slug' => 'default', 'name' => 'Renamed', 'enabled' => 0]],
            $this->integrations($organizationId),
        );
        $this->assertSame($integrationId, $this->defaultId($organizationId));
        $this->assertMoved($organizationId, $connection, true);
    }

    public function testAPasswordStoredBeforeTheBackfillStillDecrypts(): void
    {
        $organizationId = $this->fixtures->organization();
        $connection = $this->connection($organizationId, true);
        $cipher = new PasswordCipher(new EncryptionKeys('backfill-test-smtp-encryption-key-0123456789abcdef'));
        $password = 'pw-' . bin2hex(random_bytes(12));
        $this->pdo->prepare('UPDATE smtp_connections SET password = :password WHERE id = :id')->execute([
            'password' => $cipher->encrypt($password, $organizationId, $connection),
            'id' => $connection,
        ]);

        $this->backfill();

        $row = $this->connectionRow($connection);
        $this->assertSame($password, $cipher->decrypt((string) $row['password'], $organizationId, $connection));
    }

    public function testTheReRunPicksUpRowsInsertedAfterTheFirstRunWithoutDuplicating(): void
    {
        $organizationId = $this->fixtures->organization();
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $this->backfill();
        $integrationId = $this->defaultId($organizationId);

        $newConnection = $this->connection($organizationId, true);
        $newToken = $this->fixtures->apiToken(organizationId: $organizationId);
        $newOrganization = $this->fixtures->organization();
        $newOrganizationConnection = $this->connection($newOrganization, false);
        $newOrganizationToken = $this->fixtures->apiToken(organizationId: $newOrganization);

        $this->backfill(self::RERUN_VERSIONS);
        $this->backfill(self::RERUN_VERSIONS);

        $this->assertCount(1, $this->integrations($organizationId));
        $this->assertCount(1, $this->integrations($newOrganization));
        $this->assertMoved($organizationId, $newConnection, true);
        $this->assertMoved($newOrganization, $newOrganizationConnection, false);
        $this->assertSame([$integrationId], $this->links($token));
        $this->assertSame([$integrationId], $this->links($newToken));
        $this->assertSame([$this->defaultId($newOrganization)], $this->links($newOrganizationToken));
    }

    public function testTheReRunNeverWidensATokenLinkedToAnotherIntegration(): void
    {
        $organizationId = $this->fixtures->organization();
        $other = $this->fixtures->integration($organizationId, 'invoices');
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $this->pdo->prepare(
            'INSERT INTO api_token_integrations (api_token_id, integration_id) VALUES (:token, :integration)',
        )->execute(['token' => $token, 'integration' => $other]);

        $this->backfill(self::RERUN_VERSIONS);

        $this->assertCount(2, $this->integrations($organizationId));
        $this->assertSame([$other], $this->links($token));
    }

    /**
     * Executes the backfill migrations' statements, in order.
     *
     * @param list<int> $versions Migration versions to execute.
     */
    private function backfill(array $versions = self::BACKFILL_VERSIONS): void
    {
        $executed = [];

        foreach ((new MigrationLoader())->load(AppPath::resolve('migrations')) as $migration) {
            if (in_array($migration->version, $versions, true)) {
                $this->pdo->exec($migration->sql);
                $executed[] = $migration->version;
            }
        }

        $this->assertSame($versions, $executed);
    }

    /**
     * Inserts a connection as the previous release does, last updated long ago.
     */
    private function connection(int $organizationId, bool $active): int
    {
        $id = $this->fixtures->smtpConnection(
            organizationId: $organizationId,
            active: $active,
            integrationId: null,
        );
        $this->pdo->prepare('UPDATE smtp_connections SET updated_at = :updated_at WHERE id = :id')
            ->execute(['updated_at' => self::OLD_TIME, 'id' => $id]);

        return $id;
    }

    private function assertMoved(int $organizationId, int $connectionId, bool $active): void
    {
        $row = $this->connectionRow($connectionId);

        $this->assertSame($this->defaultId($organizationId), $row['integration_id']);
        $this->assertSame((int) $active, $row['active']);
        $this->assertSame(self::OLD_TIME, $row['updated_at']);
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionRow(int $id): array
    {
        $statement = $this->pdo->prepare(
            'SELECT integration_id, active, updated_at, password FROM smtp_connections WHERE id = :id',
        );
        $statement->execute(['id' => $id]);

        return (array) $statement->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function integrations(int $organizationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT slug, name, enabled FROM integrations WHERE organization_id = :id',
        );
        $statement->execute(['id' => $organizationId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function defaultId(int $organizationId): int
    {
        $statement = $this->pdo->prepare(
            "SELECT id FROM integrations WHERE organization_id = :id AND slug = 'default'",
        );
        $statement->execute(['id' => $organizationId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return list<int> Integration ids the token is linked to.
     */
    private function links(int $apiTokenId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT integration_id FROM api_token_integrations WHERE api_token_id = :id ORDER BY integration_id',
        );
        $statement->execute(['id' => $apiTokenId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }
}
