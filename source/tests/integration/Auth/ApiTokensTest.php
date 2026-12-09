<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Auth;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Pidgey\Auth\ApiTokenRevokeOutcome;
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
use Pidgey\Tests\Support\StatementHookPdo;
use RuntimeException;

#[CoversClass(ApiTokens::class)]
#[UsesClass(ApiTokenRevokeOutcome::class)]
#[UsesClass(ApiTokenValue::class)]
#[UsesClass(CreatedApiToken::class)]
#[UsesClass(ApiToken::class)]
#[UsesClass(ApiTokenRepository::class)]
#[UsesClass(Integration::class)]
#[UsesClass(IntegrationRepository::class)]
#[UsesClass(Transaction::class)]
#[UsesClass(Row::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
final class ApiTokensTest extends IntegrationTestCase
{
    private PDO $pdo;

    private Fixtures $fixtures;

    /**
     * No outer test transaction, because a create opens its own: every table is emptied before
     * and after each test instead.
     */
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

    public function testCreateStoresPrefixAndDigestNeverThePlainToken(): void
    {
        $organizationId = $this->fixtures->organization();

        $created = $this->apiTokens()->create($organizationId, 'CI', ['send']);

        $this->assertMatchesRegularExpression('/\Apdg_[0-9a-f]{64}\z/', $created->token);
        $this->assertSame('pdg_', $created->apiToken->tokenPrefix);
        $this->assertSame(hash('sha256', $created->token), $created->apiToken->tokenHash);
        $row = $this->pdo->query('SELECT * FROM api_tokens WHERE id = ' . $created->apiToken->id)
            ?->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($row);

        foreach ($row as $value) {
            $this->assertStringNotContainsString($created->token, (string) $value);
        }
    }

    public function testCreateLinksTheTokenToTheDefaultIntegrationOnly(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->fixtures->integration($organizationId, 'other');
        $integrationId = $this->fixtures->integration($organizationId, 'default');
        $this->fixtures->integration(slug: 'default');

        $created = $this->apiTokens()->create($organizationId, 'CI', ['send']);

        $this->assertSame([[$created->apiToken->id, $integrationId]], $this->links());
    }

    public function testCreateAddsAMissingDefaultIntegrationOnce(): void
    {
        $organizationId = $this->fixtures->organization();
        $apiTokens = $this->apiTokens();

        $first = $apiTokens->create($organizationId, 'First', ['send']);
        $second = $apiTokens->create($organizationId, 'Second', ['send']);

        $integrations = $this->pdo->query('SELECT id, organization_id, slug FROM integrations')
            ?->fetchAll(PDO::FETCH_ASSOC) ?? [];
        $this->assertCount(1, $integrations);
        $this->assertSame($organizationId, $integrations[0]['organization_id']);
        $this->assertSame('default', $integrations[0]['slug']);
        $this->assertSame(
            [[$first->apiToken->id, $integrations[0]['id']], [$second->apiToken->id, $integrations[0]['id']]],
            $this->links(),
        );
    }

    public function testAFailureWhileLinkingRollsTheTokenBack(): void
    {
        $organizationId = $this->fixtures->organization();
        $pdo = $this->hookedPdo();
        $pdo->beforeNext(
            'INSERT INTO api_token_integrations',
            static fn () => throw new RuntimeException('Simulated failure while linking'),
        );

        try {
            $this->apiTokens($pdo)->create($organizationId, 'CI', ['send']);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated failure while linking', $exception->getMessage());
        }

        $this->assertFalse($pdo->inTransaction());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM api_tokens')?->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM integrations')?->fetchColumn());
    }

    public function testListIsScopedToTheOrganizationAndOrderedById(): void
    {
        $organizationId = $this->fixtures->organization();
        $first = $this->fixtures->apiToken(organizationId: $organizationId);
        $second = $this->fixtures->apiToken(organizationId: $organizationId, revokedAt: '2026-03-02 10:00:00');
        $this->fixtures->apiToken();

        $ids = array_map(static fn (ApiToken $t): int => $t->id, $this->apiTokens()->list($organizationId));

        $this->assertSame([$first, $second], $ids);
    }

    public function testRevokeOutcomes(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $organizationId);
        $foreign = $this->fixtures->apiToken();
        $apiTokens = $this->apiTokens();

        $this->assertSame(ApiTokenRevokeOutcome::Revoked, $apiTokens->revoke($organizationId, $id));
        $this->assertSame(ApiTokenRevokeOutcome::AlreadyRevoked, $apiTokens->revoke($organizationId, $id));
        $this->assertSame(ApiTokenRevokeOutcome::NotFound, $apiTokens->revoke($organizationId, $foreign));
        $this->assertSame(ApiTokenRevokeOutcome::NotFound, $apiTokens->revoke($organizationId, $id + 1000000));
    }

    public function testCreateFailureDoesNotLeakThePlainTokenInTheTrace(): void
    {
        $apiTokens = $this->apiTokens();

        try {
            $apiTokens->create($this->fixtures->organization() + 1000000, 'Orphan', ['send']);
            $this->fail('Expected a PDOException.');
        } catch (PDOException $exception) {
            $this->assertDoesNotMatchRegularExpression('/pdg_[0-9a-f]{8}/', $exception->getTraceAsString());
        }
    }

    private function apiTokens(?PDO $pdo = null): ApiTokens
    {
        $pdo ??= $this->pdo;

        return new ApiTokens(new ApiTokenRepository($pdo), new IntegrationRepository($pdo), new Transaction($pdo));
    }

    private function hookedPdo(): StatementHookPdo
    {
        $factory = new PdoFactory();
        $config = self::config();

        return new StatementHookPdo(
            $factory->dsn($config, true),
            $config->user,
            $config->password,
            $factory->options(),
        );
    }

    /**
     * @return list<array{int, int}> Every link as `[api token id, integration id]`.
     */
    private function links(): array
    {
        return $this->pdo->query(
            'SELECT api_token_id, integration_id FROM api_token_integrations ORDER BY api_token_id, integration_id',
        )?->fetchAll(PDO::FETCH_NUM) ?? [];
    }
}
