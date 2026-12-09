<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Auth;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Pidgey\Auth\ApiTokens;
use Pidgey\Auth\ApiTokenValue;
use Pidgey\Auth\CreatedApiToken;
use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\Env;
use Pidgey\Infra\PdoFactory;
use Pidgey\Infra\Transaction;
use Pidgey\Model\ApiToken;
use Pidgey\Model\Integration;
use Pidgey\Model\Row;
use Pidgey\Repository\ApiTokenRepository;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Tests\Support\DatabaseCleaner;
use Pidgey\Tests\Support\Fixtures;
use Pidgey\Tests\Support\IntegrationTestCase;

/**
 * Two creations racing for an organization's missing default integration: a child process
 * (`default-integration-holder.php`) holds its uncommitted insert while a token is created here.
 */
#[CoversClass(ApiTokens::class)]
#[CoversClass(IntegrationRepository::class)]
#[UsesClass(ApiTokenValue::class)]
#[UsesClass(CreatedApiToken::class)]
#[UsesClass(ApiToken::class)]
#[UsesClass(Integration::class)]
#[UsesClass(Row::class)]
#[UsesClass(ApiTokenRepository::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
#[UsesClass(Transaction::class)]
final class ApiTokensConcurrencyTest extends IntegrationTestCase
{
    private const HOLDER = __DIR__ . '/../../fixtures/scripts/default-integration-holder.php';

    private const HOLD_MILLISECONDS = 1000;

    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = self::pdo();
        DatabaseCleaner::truncateAll($this->pdo);
    }

    protected function tearDown(): void
    {
        DatabaseCleaner::truncateAll($this->pdo);

        parent::tearDown();
    }

    public function testConcurrentCreationsEndWithOneDefaultIntegration(): void
    {
        $organizationId = (new Fixtures($this->pdo))->organization();
        $process = proc_open(
            [PHP_BINARY, self::HOLDER, (string) $organizationId, (string) self::HOLD_MILLISECONDS],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);

        try {
            stream_set_timeout($pipes[1], 10);
            $this->assertSame("LOCKED\n", fgets($pipes[1]));

            $started = microtime(true);
            $created = $this->apiTokens()->create($organizationId, 'CI', ['send']);
            $waited = microtime(true) - $started;
        } finally {
            $stderr = (string) stream_get_contents($pipes[2]);
            array_map(fclose(...), $pipes);
            $exitCode = proc_close($process);
        }

        $this->assertSame('', $stderr);
        $this->assertSame(0, $exitCode);
        $this->assertGreaterThanOrEqual(self::HOLD_MILLISECONDS / 1000 * 0.5, $waited);
        $integrations = $this->pdo->query('SELECT id FROM integrations')?->fetchAll(PDO::FETCH_COLUMN) ?? [];
        $this->assertCount(1, $integrations);
        $links = $this->pdo->query('SELECT api_token_id, integration_id FROM api_token_integrations')
            ?->fetchAll(PDO::FETCH_NUM);
        $this->assertSame([[$created->apiToken->id, $integrations[0]]], $links);
    }

    private function apiTokens(): ApiTokens
    {
        $pdo = self::pdo();

        return new ApiTokens(new ApiTokenRepository($pdo), new IntegrationRepository($pdo), new Transaction($pdo));
    }
}
