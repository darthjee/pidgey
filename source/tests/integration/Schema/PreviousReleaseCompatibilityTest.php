<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Schema;

use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use Pidgey\Tests\Support\RepositoryTestCase;

/**
 * The previous release keeps serving while `bin/migrate` runs, and serves again after a rollback:
 * its statements, inlined here as it runs them (connections written with `integration_id` only,
 * activated per integration and listed through `integrations`), must still work on the migrated
 * schema.
 */
#[CoversNothing]
final class PreviousReleaseCompatibilityTest extends RepositoryTestCase
{
    private const CONNECTION_COLUMNS = 'c.id, i.organization_id, c.integration_id, c.name, c.host, c.port, '
        . 'c.encryption, c.username, c.password, c.from_address, c.active, c.created_at, c.updated_at';

    private const TOKEN_COLUMNS = 'id, organization_id, name, token_prefix, token_hash, scopes, created_at, '
        . 'last_used_at, revoked_at';

    public function testConnectionsAreInsertedActivatedDeactivatedAndListed(): void
    {
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);
        $first = $this->insertConnection($integrationId);
        $second = $this->insertConnection($integrationId);

        $this->activate($integrationId, $first);
        $this->activate($integrationId, $second);

        $this->assertSame([0, 1], array_column($this->listConnections($organizationId), 'active'));

        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = FALSE WHERE integration_id = :integration_id AND id = :id',
        )->execute(['integration_id' => $integrationId, 'id' => $second]);

        $connections = $this->listConnections($organizationId);
        $this->assertSame([$first, $second], array_column($connections, 'id'));
        $this->assertSame([0, 0], array_column($connections, 'active'));
    }

    public function testTwoIntegrationsOfOneOrganizationMayEachHaveAnActiveConnection(): void
    {
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);
        $otherId = $this->fixtures->integration($organizationId);

        $this->activate($integrationId, $this->insertConnection($integrationId));
        $this->activate($otherId, $this->insertConnection($otherId));

        $this->assertSame([1, 1], array_column($this->listConnections($organizationId), 'active'));
    }

    public function testTokensAreInsertedWithoutALinkAndListed(): void
    {
        $organizationId = $this->fixtures->organization();

        $this->pdo->prepare(
            'INSERT INTO api_tokens (organization_id, name, token_prefix, token_hash, scopes) '
            . 'VALUES (:organization_id, :name, :token_prefix, :token_hash, :scopes)',
        )->execute([
            'organization_id' => $organizationId,
            'name' => 'Old release',
            'token_prefix' => 'pdg_',
            'token_hash' => bin2hex(random_bytes(32)),
            'scopes' => '["send"]',
        ]);
        $id = (int) $this->pdo->lastInsertId();

        $statement = $this->pdo->prepare(
            'SELECT ' . self::TOKEN_COLUMNS . ' FROM api_tokens WHERE organization_id = :organization_id ORDER BY id',
        );
        $statement->execute(['organization_id' => $organizationId]);
        $this->assertSame([$id], array_column($statement->fetchAll(PDO::FETCH_ASSOC), 'id'));
    }

    private function insertConnection(int $integrationId): int
    {
        $this->pdo->prepare(
            'INSERT INTO smtp_connections '
            . '(integration_id, name, host, port, encryption, username, password, from_address) '
            . 'VALUES (:integration_id, :name, :host, :port, :encryption, :username, :password, :from_address)',
        )->execute([
            'integration_id' => $integrationId,
            'name' => 'Old release',
            'host' => 'mailpit',
            'port' => 1025,
            'encryption' => 'none',
            'username' => null,
            'password' => null,
            'from_address' => 'noreply@example.com',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function activate(int $integrationId, int $id): void
    {
        $params = ['integration_id' => $integrationId, 'id' => $id];
        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = FALSE '
            . 'WHERE integration_id = :integration_id AND id <> :id AND active = TRUE',
        )->execute($params);
        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = TRUE WHERE integration_id = :integration_id AND id = :id',
        )->execute($params);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listConnections(int $organizationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::CONNECTION_COLUMNS . ' FROM smtp_connections c '
            . 'JOIN integrations i ON i.id = c.integration_id '
            . 'WHERE i.organization_id = :organization_id ORDER BY c.id',
        );
        $statement->execute(['organization_id' => $organizationId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
