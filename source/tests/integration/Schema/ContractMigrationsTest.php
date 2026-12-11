<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Schema;

use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use Pidgey\Crypto\EncryptionKeys;
use Pidgey\Crypto\PasswordCipher;
use Pidgey\Infra\AppPath;
use Pidgey\Infra\Migrations\MigrationException;
use Pidgey\Infra\Migrations\MigrationLoader;
use Pidgey\Infra\Migrations\MigrationRunner;
use Pidgey\Tests\Support\Fixtures;
use Pidgey\Tests\Support\IntegrationTestCase;
use Pidgey\Tests\Support\ThrowawayDatabase;

/**
 * The integrations contract migrations (`0025`-`0030`). The shared test database is already
 * contracted, so each test migrates its own throwaway database up to an earlier version, seeds
 * rows the way the pre-integrations release writes them and then applies the rest.
 */
#[CoversNothing]
final class ContractMigrationsTest extends IntegrationTestCase
{
    private const BEFORE_CONTRACT = 24;

    private const RERUNS = [25, 26, 27];

    private const LAST = 30;

    private const OLD_TIME = '2020-01-02 03:04:05';

    private ThrowawayDatabase $database;

    private string $directory;

    private PDO $pdo;

    private Fixtures $fixtures;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pidgey_contract_' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->database = new ThrowawayDatabase(self::config());
        $this->pdo = $this->database->pdo();
        $this->fixtures = new Fixtures($this->pdo);
    }

    protected function tearDown(): void
    {
        $this->database->drop();
        array_map('unlink', glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testRowsWrittenDuringTheDeployWindowAreFixed(): void
    {
        $this->migrateUpTo(self::BEFORE_CONTRACT);
        $organizationId = $this->fixtures->organization();
        $connection = $this->legacyConnection($organizationId, true);
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $revoked = $this->fixtures->apiToken(organizationId: $organizationId, revokedAt: self::OLD_TIME);
        $connectionOnly = $this->fixtures->organization();
        $inactive = $this->legacyConnection($connectionOnly, false);
        $tokenOnly = $this->fixtures->organization();
        $onlyToken = $this->fixtures->apiToken(organizationId: $tokenOnly);

        $this->migrateUpTo(self::LAST);

        foreach ([$organizationId, $connectionOnly, $tokenOnly] as $id) {
            $this->assertSame(['default'], $this->slugs($id));
        }

        $this->assertSame(
            ['integration_id' => $this->defaultId($organizationId), 'active' => 1, 'updated_at' => self::OLD_TIME],
            $this->connectionRow($connection),
        );
        $this->assertSame(
            ['integration_id' => $this->defaultId($connectionOnly), 'active' => 0, 'updated_at' => self::OLD_TIME],
            $this->connectionRow($inactive),
        );
        $this->assertSame([$this->defaultId($organizationId)], $this->links($token));
        $this->assertSame([$this->defaultId($tokenOnly)], $this->links($onlyToken));
        $this->assertSame([], $this->links($revoked));
    }

    public function testADeletedDefaultIntegrationIsNotBroughtBack(): void
    {
        $this->migrateUpTo(self::BEFORE_CONTRACT);
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId, 'invoices');
        $this->fixtures->insert('smtp_connections', $this->connectionValues() + ['integration_id' => $integrationId]);
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $this->fixtures->apiTokenIntegration($token, $integrationId);
        $revoked = $this->fixtures->apiToken(organizationId: $organizationId, revokedAt: self::OLD_TIME);
        $empty = $this->fixtures->organization();

        $this->migrateUpTo(self::LAST);

        $this->assertSame(['invoices'], $this->slugs($organizationId));
        $this->assertSame([], $this->slugs($empty));
        $this->assertSame([$integrationId], $this->links($token));
        $this->assertSame([], $this->links($revoked));
    }

    public function testRunningTheBackfillsTwiceDuplicatesNothing(): void
    {
        $this->migrateUpTo(self::BEFORE_CONTRACT);
        $organizationId = $this->fixtures->organization();
        $connection = $this->legacyConnection($organizationId, true);
        $token = $this->fixtures->apiToken(organizationId: $organizationId);

        $this->execute(self::RERUNS);
        $integrationId = $this->defaultId($organizationId);
        $this->execute(self::RERUNS);

        $this->assertSame(['default'], $this->slugs($organizationId));
        $this->assertSame($integrationId, $this->defaultId($organizationId));
        $this->assertSame($integrationId, $this->connectionRow($connection)['integration_id']);
        $this->assertSame([$integrationId], $this->links($token));
    }

    public function testAConnectionLeftWithoutAnIntegrationStopsTheContract(): void
    {
        $this->migrateUpTo(max(self::RERUNS));
        $connection = $this->legacyConnection($this->fixtures->organization(), true);

        try {
            $this->migrateUpTo(self::LAST);
            $this->fail('Expected a MigrationException');
        } catch (MigrationException $exception) {
            $this->assertStringContainsString('0028_', $exception->getMessage());
            $this->assertStringContainsString('Invalid use of NULL value', $exception->getMessage());
        }

        $this->assertSame('YES', $this->columns()['integration_id']);
        $this->assertArrayHasKey('organization_id', $this->columns());
        $this->assertNull($this->connectionRow($connection)['integration_id']);
        $this->assertSame(
            max(self::RERUNS),
            (int) $this->pdo->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn(),
        );
    }

    public function testTheContractLeavesTheFinalShape(): void
    {
        $this->migrateUpTo(self::LAST);

        $columns = $this->columns();
        $this->assertArrayNotHasKey('organization_id', $columns);
        $this->assertArrayNotHasKey('active_organization_id', $columns);
        $this->assertSame('NO', $columns['integration_id']);
        $this->assertNotContains('fk_smtp_connections_organization_id', $this->names('table_constraints'));
        $this->assertNotContains('ix_smtp_connections_organization_id', $this->names('statistics'));
        $this->assertContains('fk_smtp_connections_integration_id', $this->names('table_constraints'));
        $this->assertContains('ix_smtp_connections_integration_id', $this->names('statistics'));
    }

    public function testAPasswordStoredBeforeTheContractStillDecrypts(): void
    {
        $this->migrateUpTo(self::BEFORE_CONTRACT);
        $organizationId = $this->fixtures->organization();
        $connection = $this->legacyConnection($organizationId, true);
        $cipher = new PasswordCipher(new EncryptionKeys('contract-test-smtp-encryption-key-0123456789abcdef'));
        $password = 'pw-' . bin2hex(random_bytes(12));
        $this->pdo->prepare('UPDATE smtp_connections SET password = :password WHERE id = :id')->execute([
            'password' => $cipher->encrypt($password, $organizationId, $connection),
            'id' => $connection,
        ]);

        $this->migrateUpTo(self::LAST);

        $statement = $this->pdo->prepare(
            'SELECT c.password, i.organization_id FROM smtp_connections c'
            . ' JOIN integrations i ON i.id = c.integration_id WHERE c.id = :id',
        );
        $statement->execute(['id' => $connection]);
        $row = (array) $statement->fetch(PDO::FETCH_ASSOC);

        $this->assertSame(
            $password,
            $cipher->decrypt((string) $row['password'], (int) $row['organization_id'], $connection),
        );
    }

    /**
     * Copies the migrations up to `$version` into the temporary directory and applies the
     * pending ones.
     */
    private function migrateUpTo(int $version): void
    {
        foreach ((new MigrationLoader())->load(AppPath::resolve('migrations')) as $migration) {
            if ($migration->version <= $version) {
                copy($migration->path, $this->directory . '/' . basename($migration->path));
            }
        }

        (new MigrationRunner($this->pdo, $this->database->name(), $this->directory, 5))->migrate();
    }

    /**
     * Executes the statements of the given migrations, in order, without recording them.
     *
     * @param list<int> $versions Migration versions to execute.
     */
    private function execute(array $versions): void
    {
        foreach ((new MigrationLoader())->load(AppPath::resolve('migrations')) as $migration) {
            if (in_array($migration->version, $versions, true)) {
                $this->pdo->exec($migration->sql);
            }
        }
    }

    /**
     * Inserts a connection as the pre-integrations release does, last updated long ago.
     */
    private function legacyConnection(int $organizationId, bool $active): int
    {
        return $this->fixtures->insert('smtp_connections', [
            'organization_id' => $organizationId,
            'active' => (int) $active,
            'updated_at' => self::OLD_TIME,
        ] + $this->connectionValues());
    }

    /**
     * @return array<string, mixed> The columns every connection row needs.
     */
    private function connectionValues(): array
    {
        return [
            'name' => $this->fixtures->unique('smtp'),
            'host' => 'mailpit',
            'port' => 1025,
            'encryption' => 'none',
            'from_address' => 'noreply@example.com',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionRow(int $id): array
    {
        $statement = $this->pdo->prepare(
            'SELECT integration_id, active, updated_at FROM smtp_connections WHERE id = :id',
        );
        $statement->execute(['id' => $id]);

        return (array) $statement->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<string> Slugs of the organization's integrations.
     */
    private function slugs(int $organizationId): array
    {
        $statement = $this->pdo->prepare('SELECT slug FROM integrations WHERE organization_id = :id');
        $statement->execute(['id' => $organizationId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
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

    /**
     * @return array<string, string> `smtp_connections` column name => `YES`/`NO` nullability.
     */
    private function columns(): array
    {
        $statement = $this->pdo->query(
            'SELECT column_name, is_nullable FROM information_schema.columns'
            . " WHERE table_schema = DATABASE() AND table_name = 'smtp_connections'",
        );

        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * @param 'table_constraints'|'statistics' $view `information_schema` view to read.
     *
     * @return list<string> Constraint or index names of `smtp_connections`.
     */
    private function names(string $view): array
    {
        $column = $view === 'statistics' ? 'index_name' : 'constraint_name';
        $statement = $this->pdo->query(
            "SELECT {$column} FROM information_schema.{$view}"
            . " WHERE table_schema = DATABASE() AND table_name = 'smtp_connections'",
        );

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }
}
