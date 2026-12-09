<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Schema;

use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use Pidgey\Tests\Support\RepositoryTestCase;

/**
 * The previous release keeps serving while `bin/migrate` runs: its statements, inlined here as
 * it runs them (no `integration_id`, no link), must still work on the migrated schema.
 */
#[CoversNothing]
final class PreviousReleaseCompatibilityTest extends RepositoryTestCase
{
    private const CONNECTION_COLUMNS = 'id, organization_id, name, host, port, encryption, username, '
        . 'password, from_address, active, created_at, updated_at';

    private const TOKEN_COLUMNS = 'id, organization_id, name, token_prefix, token_hash, scopes, created_at, '
        . 'last_used_at, revoked_at';

    public function testConnectionsAreInsertedActivatedDeactivatedAndListed(): void
    {
        $organizationId = $this->fixtures->organization();
        $first = $this->insertConnection($organizationId);
        $second = $this->insertConnection($organizationId);

        $this->activate($organizationId, $first);
        $this->activate($organizationId, $second);

        $this->assertSame([0, 1], array_column($this->listConnections($organizationId), 'active'));

        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = FALSE WHERE organization_id = :organization_id AND id = :id',
        )->execute(['organization_id' => $organizationId, 'id' => $second]);

        $connections = $this->listConnections($organizationId);
        $this->assertSame([$first, $second], array_column($connections, 'id'));
        $this->assertSame([0, 0], array_column($connections, 'active'));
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

    private function insertConnection(int $organizationId): int
    {
        $this->pdo->prepare(
            'INSERT INTO smtp_connections '
            . '(organization_id, name, host, port, encryption, username, password, from_address) '
            . 'VALUES (:organization_id, :name, :host, :port, :encryption, :username, :password, :from_address)',
        )->execute([
            'organization_id' => $organizationId,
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

    private function activate(int $organizationId, int $id): void
    {
        $params = ['organization_id' => $organizationId, 'id' => $id];
        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = FALSE '
            . 'WHERE organization_id = :organization_id AND id <> :id AND active = TRUE',
        )->execute($params);
        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = TRUE WHERE organization_id = :organization_id AND id = :id',
        )->execute($params);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listConnections(int $organizationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::CONNECTION_COLUMNS . ' FROM smtp_connections '
            . 'WHERE organization_id = :organization_id ORDER BY id',
        );
        $statement->execute(['organization_id' => $organizationId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
