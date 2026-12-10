<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Repository;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\Env;
use Pidgey\Infra\PdoFactory;
use Pidgey\Model\ApiToken;
use Pidgey\Model\Row;
use Pidgey\Repository\ApiTokenRepository;
use Pidgey\Tests\Support\RepositoryTestCase;

#[CoversClass(ApiTokenRepository::class)]
#[UsesClass(ApiToken::class)]
#[UsesClass(Row::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
final class ApiTokenRepositoryTest extends RepositoryTestCase
{
    private ApiTokenRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new ApiTokenRepository($this->pdo);
    }

    public function testCreateReturnsEveryField(): void
    {
        $organizationId = $this->fixtures->organization();
        $tokenHash = str_repeat('a', 64);

        $token = $this->repository->create($organizationId, 'CI pipeline', 'pdg_abcd', $tokenHash, ['send']);

        $this->assertGreaterThan(0, $token->id);
        $this->assertSame($organizationId, $token->organizationId);
        $this->assertSame('CI pipeline', $token->name);
        $this->assertSame('pdg_abcd', $token->tokenPrefix);
        $this->assertSame($tokenHash, $token->tokenHash);
        $this->assertSame(['send'], $token->scopes);
        $this->assertSame('UTC', $token->createdAt->getTimezone()->getName());
        $this->assertNull($token->lastUsedAt);
        $this->assertNull($token->revokedAt);
        $this->assertEquals($token, $this->repository->findInOrganization($organizationId, $token->id));
    }

    public function testCreateRoundTripsSeveralScopesInOrder(): void
    {
        $organizationId = $this->fixtures->organization();

        $token = $this->repository->create(
            $organizationId,
            'Multi',
            'pdg_',
            str_repeat('b', 64),
            ['send', 'read', 'admin'],
        );

        $this->assertSame(['send', 'read', 'admin'], $token->scopes);
        $this->assertSame(
            ['send', 'read', 'admin'],
            $this->repository->findByTokenHash(str_repeat('b', 64))?->scopes,
        );
    }

    public function testCreateRejectsADuplicateTokenHash(): void
    {
        $tokenHash = str_repeat('c', 64);
        $this->fixtures->apiToken(tokenHash: $tokenHash);

        $this->expectException(PDOException::class);

        $this->repository->create($this->fixtures->organization(), 'Copy', 'pdg_', $tokenHash, ['send']);
    }

    public function testCreateRejectsAnUnknownOrganization(): void
    {
        $this->fixtures->organization();
        $maxId = (int) $this->pdo->query('SELECT MAX(id) FROM organizations')->fetchColumn();

        $this->expectException(PDOException::class);

        $this->repository->create($maxId + 1000000, 'Orphan', 'pdg_', str_repeat('d', 64), ['send']);
    }

    public function testFindInOrganizationFindsAFixtureRow(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $organizationId, name: 'Deploy');

        $token = $this->repository->findInOrganization($organizationId, $id);

        $this->assertSame($id, $token?->id);
        $this->assertSame($organizationId, $token?->organizationId);
        $this->assertSame('Deploy', $token?->name);
        $this->assertSame('pdg_', $token?->tokenPrefix);
        $this->assertSame(['send'], $token?->scopes);
    }

    public function testFindInOrganizationReturnsNullWhenNotFound(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $organizationId);

        $this->assertNull($this->repository->findInOrganization($organizationId, $id + 1000000));
    }

    public function testFindInOrganizationIgnoresATokenOfAnotherOrganization(): void
    {
        $organizationId = $this->fixtures->organization();
        $otherTokenId = $this->fixtures->apiToken();

        $this->assertNull($this->repository->findInOrganization($organizationId, $otherTokenId));
    }

    public function testFindByTokenHashFindsATokenOfAnyOrganization(): void
    {
        $tokenHash = str_repeat('e', 64);
        $firstOrganizationId = $this->fixtures->organization();
        $secondOrganizationId = $this->fixtures->organization();
        $this->fixtures->apiToken(organizationId: $firstOrganizationId);
        $id = $this->fixtures->apiToken(organizationId: $secondOrganizationId, tokenHash: $tokenHash);

        $token = $this->repository->findByTokenHash($tokenHash);

        $this->assertSame($id, $token?->id);
        $this->assertSame($secondOrganizationId, $token?->organizationId);
    }

    public function testFindByTokenHashReturnsNullWhenNotFound(): void
    {
        $this->fixtures->apiToken(tokenHash: str_repeat('e', 64));

        $this->assertNull($this->repository->findByTokenHash(str_repeat('f', 64)));
    }

    public function testFindByTokenHashReturnsARevokedToken(): void
    {
        $tokenHash = str_repeat('1', 64);
        $id = $this->fixtures->apiToken(
            tokenHash: $tokenHash,
            lastUsedAt: '2026-03-01 09:00:00',
            revokedAt: '2026-03-02 10:00:00',
        );

        $token = $this->repository->findByTokenHash($tokenHash);

        $this->assertSame($id, $token?->id);
        $this->assertSame('2026-03-01 09:00:00', $token?->lastUsedAt?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-02 10:00:00', $token?->revokedAt?->format('Y-m-d H:i:s'));
    }

    public function testListByOrganizationOrdersByIdIncludesRevokedAndExcludesOthers(): void
    {
        $organizationId = $this->fixtures->organization();
        $first = $this->fixtures->apiToken(organizationId: $organizationId);
        $second = $this->fixtures->apiToken(organizationId: $organizationId, revokedAt: '2026-03-02 10:00:00');
        $this->fixtures->apiToken();

        $tokens = $this->repository->listByOrganization($organizationId);

        $this->assertSame([$first, $second], array_map(static fn (ApiToken $t): int => $t->id, $tokens));
        $this->assertNotNull($tokens[1]->revokedAt);
    }

    public function testListByOrganizationReturnsEmptyListWithoutTokens(): void
    {
        $this->assertSame([], $this->repository->listByOrganization($this->fixtures->organization()));
    }

    public function testRevokeChangesOnlyTheFirstTime(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $organizationId);

        $this->assertTrue($this->repository->revoke($organizationId, $id));
        $firstRevokedAt = $this->repository->findInOrganization($organizationId, $id)?->revokedAt;
        $this->assertNotNull($firstRevokedAt);

        $this->assertFalse($this->repository->revoke($organizationId, $id));
        $this->assertEquals($firstRevokedAt, $this->repository->findInOrganization($organizationId, $id)?->revokedAt);
    }

    public function testRevokeIgnoresATokenOfAnotherOrganization(): void
    {
        $organizationId = $this->fixtures->organization();
        $otherOrganizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $otherOrganizationId);

        $this->assertFalse($this->repository->revoke($organizationId, $id));
        $this->assertNull($this->repository->findInOrganization($otherOrganizationId, $id)?->revokedAt);
    }

    public function testRevokeReturnsFalseForAnUnknownId(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $organizationId);

        $this->assertFalse($this->repository->revoke($organizationId, $id + 1000000));
    }

    public function testFindWithApprovedUserReturnsTheTokenOfAnOrganizationWithAnApprovedUser(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->fixtures->user(organizationId: $organizationId, status: 'pending');
        $this->fixtures->user(organizationId: $organizationId, status: 'approved');
        $id = $this->fixtures->apiToken(organizationId: $organizationId, tokenHash: str_repeat('d', 64));

        $token = $this->repository->findByTokenHashWithApprovedUser(str_repeat('d', 64));

        $this->assertSame($id, $token?->id);
        $this->assertSame($organizationId, $token?->organizationId);
    }

    public function testFindWithApprovedUserReturnsRevokedTokensToo(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->fixtures->user(organizationId: $organizationId);
        $this->fixtures->apiToken(
            organizationId: $organizationId,
            tokenHash: str_repeat('e', 64),
            revokedAt: '2026-01-01 00:00:00',
        );

        $this->assertNotNull($this->repository->findByTokenHashWithApprovedUser(str_repeat('e', 64))?->revokedAt);
    }

    public function testFindWithApprovedUserIgnoresAnOrganizationWithoutApprovedUsers(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->fixtures->user(organizationId: $organizationId, status: 'pending');
        $this->fixtures->user(organizationId: $organizationId, status: 'denied');
        $this->fixtures->apiToken(organizationId: $organizationId, tokenHash: str_repeat('f', 64));

        $this->assertNull($this->repository->findByTokenHashWithApprovedUser(str_repeat('f', 64)));
    }

    public function testFindWithApprovedUserIgnoresAnApprovedUserOfAnotherOrganization(): void
    {
        $this->fixtures->user(status: 'approved');
        $this->fixtures->apiToken(tokenHash: str_repeat('1', 64));

        $this->assertNull($this->repository->findByTokenHashWithApprovedUser(str_repeat('1', 64)));
    }

    public function testFindWithApprovedUserReturnsNullForAnUnknownDigest(): void
    {
        $this->assertNull($this->repository->findByTokenHashWithApprovedUser(str_repeat('2', 64)));
    }

    public function testTouchLastUsedAtStampsOnlyThatToken(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $organizationId);
        $otherId = $this->fixtures->apiToken(organizationId: $organizationId);

        $this->repository->touchLastUsedAt($id, new DateTimeImmutable('2026-11-22 10:30:15', new DateTimeZone('UTC')));

        $this->assertSame(
            '2026-11-22 10:30:15',
            $this->repository->findInOrganization($organizationId, $id)?->lastUsedAt?->format('Y-m-d H:i:s'),
        );
        $this->assertNull($this->repository->findInOrganization($organizationId, $otherId)?->lastUsedAt);
    }

    public function testTouchLastUsedAtConvertsToUtc(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $organizationId);

        $this->repository->touchLastUsedAt(
            $id,
            new DateTimeImmutable('2026-11-22 10:00:00', new DateTimeZone('America/Sao_Paulo')),
        );

        $this->assertSame(
            '2026-11-22 13:00:00',
            $this->repository->findInOrganization($organizationId, $id)?->lastUsedAt?->format('Y-m-d H:i:s'),
        );
    }

    public function testLinkIntegrationLinksATokenToAnIntegrationOfItsOrganization(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $organizationId);
        $integrationId = $this->fixtures->integration($organizationId);

        $this->repository->linkIntegration($organizationId, $id, $integrationId);

        $this->assertSame([$integrationId], $this->linkedIntegrationIds($id));
    }

    /**
     * Which of the three arguments belong to another organization.
     *
     * @return array<string, array{bool, bool, bool}>
     */
    public static function foreignLinks(): array
    {
        return [
            'foreign integration' => [false, false, true],
            'foreign token' => [false, true, false],
            'foreign caller' => [true, false, false],
            'foreign token and integration' => [false, true, true],
        ];
    }

    #[DataProvider('foreignLinks')]
    public function testLinkIntegrationNeverCrossesOrganizations(
        bool $foreignCaller,
        bool $foreignToken,
        bool $foreignIntegration,
    ): void {
        $own = $this->fixtures->organization();
        $other = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $foreignToken ? $other : $own);
        $integrationId = $this->fixtures->integration($foreignIntegration ? $other : $own);

        try {
            $this->repository->linkIntegration($foreignCaller ? $other : $own, $id, $integrationId);
            $this->fail('Expected a LogicException.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('cannot be linked', $exception->getMessage());
        }

        $this->assertSame([], $this->linkedIntegrationIds($id));
    }

    public function testIntegrationsByTokenGroupsTheLinksOrderedByIntegrationId(): void
    {
        $own = $this->fixtures->organization();
        $first = $this->fixtures->integration($own, 'default', 'Default');
        $second = $this->fixtures->integration($own, 'invoices', 'Invoices');
        $both = $this->fixtures->apiToken(organizationId: $own);
        $one = $this->fixtures->apiToken(organizationId: $own, revokedAt: '2026-03-02 10:00:00');
        $none = $this->fixtures->apiToken(organizationId: $own);
        $notAsked = $this->fixtures->apiToken(organizationId: $own);
        $this->repository->linkIntegration($own, $both, $second);
        $this->repository->linkIntegration($own, $both, $first);
        $this->repository->linkIntegration($own, $one, $second);
        $this->repository->linkIntegration($own, $notAsked, $first);

        $default = ['id' => $first, 'slug' => 'default', 'name' => 'Default'];
        $invoices = ['id' => $second, 'slug' => 'invoices', 'name' => 'Invoices'];
        $this->assertSame(
            [$both => [$default, $invoices], $one => [$invoices]],
            $this->repository->integrationsByToken($own, [$both, $one, $none]),
        );
    }

    public function testIntegrationsByTokenShowsNothingOfAnotherOrganization(): void
    {
        $other = $this->fixtures->organization();
        $id = $this->fixtures->apiToken(organizationId: $other);
        $this->repository->linkIntegration($other, $id, $this->fixtures->integration($other));

        $this->assertSame([], $this->repository->integrationsByToken($this->fixtures->organization(), [$id]));
        $this->assertSame([], $this->repository->integrationsByToken($other, []));
    }

    /**
     * @return list<int>
     */
    private function linkedIntegrationIds(int $apiTokenId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT integration_id FROM api_token_integrations WHERE api_token_id = :id ORDER BY integration_id',
        );
        $statement->execute(['id' => $apiTokenId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testHasActiveTokenLinkedCountsOnlyNonRevokedTokens(): void
    {
        $repository = new ApiTokenRepository($this->pdo);
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);
        $this->assertFalse($repository->hasActiveTokenLinked($integrationId));

        $revoked = $this->fixtures->apiToken(organizationId: $organizationId, revokedAt: '2026-03-02 10:00:00');
        $this->fixtures->apiTokenIntegration($revoked, $integrationId);
        $this->assertFalse($repository->hasActiveTokenLinked($integrationId));

        $this->fixtures->apiTokenIntegration(
            $this->fixtures->apiToken(organizationId: $organizationId),
            $integrationId,
        );
        $this->assertTrue($repository->hasActiveTokenLinked($integrationId));
    }

    public function testHasLinkedIntegrationIsTrueForALinkedSlugEvenWhenItCannotSend(): void
    {
        $organizationId = $this->fixtures->organization();
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $disabled = $this->fixtures->integration($organizationId, slug: 'disabled', enabled: false);
        $unconnected = $this->fixtures->integration($organizationId, slug: 'unconnected');
        $this->fixtures->apiTokenIntegration($token, $disabled);
        $this->fixtures->apiTokenIntegration($token, $unconnected);

        $this->assertTrue($this->repository->hasLinkedIntegration($token, $organizationId, 'disabled'));
        $this->assertTrue($this->repository->hasLinkedIntegration($token, $organizationId, 'unconnected'));
    }

    public function testHasLinkedIntegrationIsFalseForASlugThatIsNotTheTokens(): void
    {
        $organizationId = $this->fixtures->organization();
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $this->fixtures->apiTokenIntegration($token, $this->fixtures->integration($organizationId, slug: 'linked'));
        $this->fixtures->integration($organizationId, slug: 'unlinked');
        $other = $this->fixtures->organization();
        $foreign = $this->fixtures->integration($other, slug: 'foreign');

        $this->assertFalse($this->repository->hasLinkedIntegration($token, $organizationId, 'unlinked'));
        $this->assertFalse($this->repository->hasLinkedIntegration($token, $organizationId, 'foreign'));
        $this->assertFalse($this->repository->hasLinkedIntegration($token, $organizationId, 'no-such-integration'));

        $this->fixtures->apiTokenIntegration($token, $foreign);

        $this->assertFalse($this->repository->hasLinkedIntegration($token, $organizationId, 'foreign'));
    }

    public function testDeleteLinksOfIntegrationKeepsTheOtherLinks(): void
    {
        $repository = new ApiTokenRepository($this->pdo);
        $organizationId = $this->fixtures->organization();
        $removed = $this->fixtures->integration($organizationId);
        $kept = $this->fixtures->integration($organizationId);
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $this->fixtures->apiTokenIntegration($token, $removed);
        $this->fixtures->apiTokenIntegration($token, $kept);

        $repository->deleteLinksOfIntegration($removed);

        $statement = $this->pdo->prepare('SELECT integration_id FROM api_token_integrations WHERE api_token_id = ?');
        $statement->execute([$token]);
        $this->assertSame([$kept], $statement->fetchAll(\PDO::FETCH_COLUMN));
    }
}
