<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Schema;

use PDO;
use Pdo\Mysql;
use PHPUnit\Framework\Attributes\CoversNothing;
use Pidgey\Infra\AppPath;
use Pidgey\Infra\Migrations\MigrationException;
use Pidgey\Infra\Migrations\MigrationLoader;
use Pidgey\Infra\Migrations\MigrationRunner;
use Pidgey\Infra\PdoFactory;
use Pidgey\Tests\Support\IntegrationTestCase;
use Pidgey\Tests\Support\ThrowawayDatabase;

/**
 * Migration `0028` makes the `smtp_connections.integration_id` foreign-key column `NOT NULL`.
 * MySQL runs that in place only in strict SQL mode; otherwise it needs a table copy, which it
 * refuses on a foreign-key column (error 1832). Migrations therefore run in a strict session.
 */
#[CoversNothing]
final class StrictMigrationSessionTest extends IntegrationTestCase
{
    private const BEFORE_NOT_NULL = 27;

    private const NOT_NULL = 28;

    private ThrowawayDatabase $database;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pidgey_strict_' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->database = new ThrowawayDatabase(self::config());
        $this->migrateUpTo($this->database->pdo(), self::BEFORE_NOT_NULL);
    }

    protected function tearDown(): void
    {
        $this->database->drop();
        array_map('unlink', glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testANonStrictSessionCannotMakeTheForeignKeyColumnNotNull(): void
    {
        $pdo = $this->database->newConnection();
        $pdo->exec("SET SESSION sql_mode = ''");

        try {
            $this->migrateUpTo($pdo, self::NOT_NULL);
            $this->fail('Expected a MigrationException');
        } catch (MigrationException $exception) {
            $this->assertStringContainsString('0028_', $exception->getMessage());
            $this->assertStringContainsString('1832', $exception->getMessage());
        }

        $this->assertSame('YES', $this->integrationIdNullability($pdo));
    }

    public function testAStrictFactorySessionMakesTheForeignKeyColumnNotNull(): void
    {
        $pdo = $this->strictConnection();
        $this->makeSessionNonStrictThenReapplyTheInitCommand($pdo);

        $this->migrateUpTo($pdo, self::NOT_NULL);

        $this->assertSame('NO', $this->integrationIdNullability($pdo));
    }

    public function testAFreshStrictConnectionIsStrict(): void
    {
        $modes = explode(',', (string) $this->strictConnection()->query('SELECT @@SESSION.sql_mode')->fetchColumn());

        $this->assertContains('STRICT_TRANS_TABLES', $modes);
    }

    public function testAnEmptySqlModeGetsNoLeadingComma(): void
    {
        $pdo = $this->strictConnection();
        $this->makeSessionNonStrictThenReapplyTheInitCommand($pdo);

        $this->assertSame('STRICT_TRANS_TABLES', $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn());
    }

    private function strictConnection(): PDO
    {
        return (new PdoFactory(strictSqlMode: true))->create($this->database->config);
    }

    /**
     * Empties the session's `sql_mode` and runs the factory's init command again, as a server
     * with a non-strict `sql_mode` would have it at connect time.
     */
    private function makeSessionNonStrictThenReapplyTheInitCommand(PDO $pdo): void
    {
        $pdo->exec("SET SESSION sql_mode = ''");
        $pdo->exec((string) (new PdoFactory(strictSqlMode: true))->options()[Mysql::ATTR_INIT_COMMAND]);
    }

    private function integrationIdNullability(PDO $pdo): string
    {
        return (string) $pdo->query(
            'SELECT is_nullable FROM information_schema.columns WHERE table_schema = DATABASE()'
            . " AND table_name = 'smtp_connections' AND column_name = 'integration_id'",
        )->fetchColumn();
    }

    /**
     * Copies the migrations up to `$version` into the temporary directory and applies the
     * pending ones through `$pdo`.
     */
    private function migrateUpTo(PDO $pdo, int $version): void
    {
        foreach ((new MigrationLoader())->load(AppPath::resolve('migrations')) as $migration) {
            if ($migration->version <= $version) {
                copy($migration->path, $this->directory . '/' . basename($migration->path));
            }
        }

        (new MigrationRunner($pdo, $this->database->name(), $this->directory, 5))->migrate();
    }
}
