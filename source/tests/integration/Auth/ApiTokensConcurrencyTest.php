<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Auth;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Pidgey\Auth\ApiTokens;
use Pidgey\Auth\ApiTokenValue;
use Pidgey\Http\ApiTokenRules;
use Pidgey\Http\HttpException;
use Pidgey\Http\ValidationFailedException;
use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\Env;
use Pidgey\Infra\PdoFactory;
use Pidgey\Infra\Transaction;
use Pidgey\Repository\ApiTokenRepository;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Tests\Support\DatabaseCleaner;
use Pidgey\Tests\Support\Fixtures;
use Pidgey\Tests\Support\IntegrationTestCase;

/**
 * The locks a token creation takes on its integrations: it serializes with a deletion (a child
 * process, `integration-delete-holder.php`) and never locks another organization's rows.
 */
#[CoversClass(ApiTokens::class)]
#[CoversClass(IntegrationRepository::class)]
#[UsesClass(ApiTokenValue::class)]
#[UsesClass(ApiTokenRules::class)]
#[UsesClass(HttpException::class)]
#[UsesClass(ValidationFailedException::class)]
#[UsesClass(ApiTokenRepository::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
#[UsesClass(Transaction::class)]
final class ApiTokensConcurrencyTest extends IntegrationTestCase
{
    private const HOLDER = __DIR__ . '/../../fixtures/scripts/integration-delete-holder.php';

    private const HOLD_MILLISECONDS = 1000;

    private PDO $pdo;

    private Fixtures $fixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = self::pdo();
        DatabaseCleaner::truncateAll($this->pdo);
        $this->fixtures = new Fixtures($this->pdo);
    }

    protected function tearDown(): void
    {
        DatabaseCleaner::truncateAll($this->pdo);

        parent::tearDown();
    }

    public function testACreationWaitsForADeletionAndThenRejectsTheDeletedIntegration(): void
    {
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);
        $process = proc_open(
            [PHP_BINARY, self::HOLDER, (string) $integrationId, (string) self::HOLD_MILLISECONDS],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $details = null;

        try {
            stream_set_timeout($pipes[1], 10);
            $this->assertSame("LOCKED\n", fgets($pipes[1]));
            $started = microtime(true);

            try {
                $this->apiTokens()->create($organizationId, 'CI', ['send'], [$integrationId]);
            } catch (ValidationFailedException $exception) {
                $details = $exception->details();
            }

            $waited = microtime(true) - $started;
        } finally {
            $stderr = (string) stream_get_contents($pipes[2]);
            array_map(fclose(...), $pipes);
            $exitCode = proc_close($process);
        }

        $this->assertSame('', $stderr);
        $this->assertSame(0, $exitCode);
        $this->assertGreaterThanOrEqual(self::HOLD_MILLISECONDS / 1000 * 0.5, $waited);
        $this->assertSame([ApiTokenRules::INTEGRATION_IDS_INVALID], $details);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM api_tokens')?->fetchColumn());
    }

    public function testOnlyTheOrganizationsOwnRowsAreLocked(): void
    {
        $organizationId = $this->fixtures->organization();
        $own = $this->fixtures->integration($organizationId);
        $foreign = $this->fixtures->integration();
        $factory = new PdoFactory();
        $holder = $factory->create(self::config());
        $other = $factory->create(self::config());
        $other->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $holder->beginTransaction();
        $other->beginTransaction();

        try {
            (new IntegrationRepository($holder))->lockIdsInOrganization($organizationId, [$own, $foreign]);

            $this->assertSame($foreign, $this->lockForUpdate($other, $foreign));
            $this->expectExceptionMessage('NOWAIT');
            $this->lockForUpdate($other, $own);
        } finally {
            $holder->rollBack();
            $other->rollBack();
        }
    }

    private function lockForUpdate(PDO $pdo, int $integrationId): int
    {
        $statement = $pdo->prepare('SELECT id FROM integrations WHERE id = ? FOR UPDATE NOWAIT');
        $statement->execute([$integrationId]);

        return (int) $statement->fetchColumn();
    }

    private function apiTokens(): ApiTokens
    {
        $pdo = self::pdo();

        return new ApiTokens(new ApiTokenRepository($pdo), new IntegrationRepository($pdo), new Transaction($pdo));
    }
}
