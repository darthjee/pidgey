<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Auth;

use Closure;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Pidgey\Auth\ApiTokenRevokeOutcome;
use Pidgey\Auth\ApiTokens;
use Pidgey\Auth\ApiTokenValue;
use Pidgey\Auth\CreatedApiToken;
use Pidgey\Auth\ListedApiToken;
use Pidgey\Http\ApiTokenRules;
use Pidgey\Http\HttpException;
use Pidgey\Http\ValidationFailedException;
use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\Env;
use Pidgey\Infra\PdoFactory;
use Pidgey\Infra\Transaction;
use Pidgey\Model\ApiToken;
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
#[UsesClass(ApiTokenRules::class)]
#[UsesClass(HttpException::class)]
#[UsesClass(ValidationFailedException::class)]
#[UsesClass(CreatedApiToken::class)]
#[UsesClass(ListedApiToken::class)]
#[UsesClass(ApiToken::class)]
#[UsesClass(ApiTokenRepository::class)]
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
        $integrationId = $this->fixtures->integration($organizationId);

        $created = $this->apiTokens()->create($organizationId, 'CI', ['send'], [$integrationId]);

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

    public function testCreateLinksTheTokenToExactlyTheRequestedIntegrations(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->fixtures->integration($organizationId, 'default');
        $first = $this->fixtures->integration($organizationId, 'invoices');
        $second = $this->fixtures->integration($organizationId, 'newsletter');

        $created = $this->apiTokens()->create($organizationId, 'CI', ['send'], [$second, $first]);

        $this->assertSame(
            [[$created->apiToken->id, $first], [$created->apiToken->id, $second]],
            $this->links(),
        );
        $this->assertSame([$first, $second], array_column($created->integrations, 'id'));
        $this->assertSame(['invoices', 'newsletter'], array_column($created->integrations, 'slug'));
        $this->assertEquals($created->integrations, $this->apiTokens()->list($organizationId)[0]->integrations);
    }

    public function testCreateAcceptsADisabledIntegrationAndOneWithoutAnActiveConnection(): void
    {
        $organizationId = $this->fixtures->organization();
        $disabled = $this->fixtures->integration($organizationId, enabled: false);
        $unconnected = $this->fixtures->integration($organizationId);

        $created = $this->apiTokens()->create($organizationId, 'CI', ['send'], [$disabled, $unconnected]);

        $this->assertSame(
            [[$created->apiToken->id, $disabled], [$created->apiToken->id, $unconnected]],
            $this->links(),
        );
    }

    #[DataProvider('unusableIds')]
    public function testCreateRejectsAnEmptyListOrAnUnusableIdAndCreatesNothing(Closure $ids): void
    {
        $organizationId = $this->fixtures->organization();
        $own = $this->fixtures->integration($organizationId);
        $foreign = $this->fixtures->integration();

        try {
            $this->apiTokens()->create($organizationId, 'CI', ['send'], $ids($own, $foreign));
            $this->fail('Expected a ValidationFailedException.');
        } catch (ValidationFailedException $exception) {
            $this->assertSame([ApiTokenRules::INTEGRATION_IDS_INVALID], $exception->details());
        }

        $this->assertFalse($this->pdo->inTransaction());
        $this->assertSame(0, $this->countTokens());
        $this->assertSame([], $this->links());
    }

    /**
     * @return array<string, array{Closure(int, int): list<int>}>
     */
    public static function unusableIds(): array
    {
        return [
            'empty' => [static fn (): array => []],
            'unknown' => [static fn (int $own, int $foreign): array => [$foreign + 1000000]],
            'foreign' => [static fn (int $own, int $foreign): array => [$foreign]],
            'own and foreign' => [static fn (int $own, int $foreign): array => [$own, $foreign]],
            'zero' => [static fn (): array => [0]],
            'negative' => [static fn (int $own): array => [-$own]],
            'largest integer' => [static fn (): array => [PHP_INT_MAX]],
            'more than one statement can bind' => [
                static fn (): array => range(1, IntegrationRepository::MAX_LOOKUP_IDS + 1),
            ],
        ];
    }

    public function testAFailureWhileLinkingRollsTheTokenBack(): void
    {
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);
        $pdo = $this->hookedPdo();
        $pdo->beforeNext(
            'INSERT INTO api_token_integrations',
            static fn () => throw new RuntimeException('Simulated failure while linking'),
        );

        try {
            $this->apiTokens($pdo)->create($organizationId, 'CI', ['send'], [$integrationId]);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated failure while linking', $exception->getMessage());
        }

        $this->assertFalse($pdo->inTransaction());
        $this->assertSame(0, $this->countTokens());
    }

    public function testListIsScopedToTheOrganizationAndOrderedById(): void
    {
        $organizationId = $this->fixtures->organization();
        $first = $this->fixtures->apiToken(organizationId: $organizationId);
        $second = $this->fixtures->apiToken(organizationId: $organizationId, revokedAt: '2026-03-02 10:00:00');
        $this->fixtures->apiToken();

        $ids = array_map(
            static fn (ListedApiToken $listed): int => $listed->apiToken->id,
            $this->apiTokens()->list($organizationId),
        );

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
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);

        try {
            $apiTokens->create($organizationId, str_repeat('a', 256), ['send'], [$integrationId]);
            $this->fail('Expected a PDOException.');
        } catch (PDOException $exception) {
            $this->assertDoesNotMatchRegularExpression('/pdg_[0-9a-f]{8}/', $exception->getTraceAsString());
        }
    }

    private function countTokens(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM api_tokens')?->fetchColumn();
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
