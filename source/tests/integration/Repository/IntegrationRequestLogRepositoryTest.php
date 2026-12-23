<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Repository;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\Env;
use Pidgey\Infra\PdoFactory;
use Pidgey\Model\IntegrationRequestLog;
use Pidgey\Model\IntegrationRequestLogOverview;
use Pidgey\Model\IntegrationRequestLogStatus;
use Pidgey\Model\Row;
use Pidgey\Repository\IntegrationRequestLogRepository;
use Pidgey\Tests\Support\RepositoryTestCase;

#[CoversClass(IntegrationRequestLogRepository::class)]
#[CoversClass(IntegrationRequestLog::class)]
#[CoversClass(IntegrationRequestLogOverview::class)]
#[UsesClass(Row::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
final class IntegrationRequestLogRepositoryTest extends RepositoryTestCase
{
    private IntegrationRequestLogRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new IntegrationRequestLogRepository($this->pdo);
    }

    public function testCreateRoundTripsEveryField(): void
    {
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);
        $apiTokenId = $this->fixtures->apiToken($organizationId);

        $log = $this->repository->create(
            $organizationId,
            $integrationId,
            $apiTokenId,
            'alice@example.com',
            IntegrationRequestLogStatus::Sent,
        );

        $this->assertSame($organizationId, $log->organizationId);
        $this->assertSame($integrationId, $log->integrationId);
        $this->assertSame($apiTokenId, $log->apiTokenId);
        $this->assertSame('alice@example.com', $log->recipient);
        $this->assertSame(IntegrationRequestLogStatus::Sent, $log->status);
    }

    public function testCreateStoresANullIntegrationId(): void
    {
        $organizationId = $this->fixtures->organization();
        $apiTokenId = $this->fixtures->apiToken($organizationId);

        $log = $this->repository->create(
            $organizationId,
            null,
            $apiTokenId,
            'bob@example.com',
            IntegrationRequestLogStatus::Failed,
        );

        $this->assertNull($log->integrationId);
    }

    public function testCreateStoresAFailedStatus(): void
    {
        $organizationId = $this->fixtures->organization();
        $apiTokenId = $this->fixtures->apiToken($organizationId);

        $log = $this->repository->create(
            $organizationId,
            null,
            $apiTokenId,
            'carol@example.com',
            IntegrationRequestLogStatus::Failed,
        );

        $this->assertSame(IntegrationRequestLogStatus::Failed, $log->status);
    }

    public function testCreatePopulatesCreatedAtFromTheDatabaseDefault(): void
    {
        $organizationId = $this->fixtures->organization();
        $apiTokenId = $this->fixtures->apiToken($organizationId);

        $before = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $log = $this->repository->create(
            $organizationId,
            null,
            $apiTokenId,
            'dave@example.com',
            IntegrationRequestLogStatus::Sent,
        );
        $after = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $this->assertGreaterThanOrEqual($before->getTimestamp(), $log->createdAt->getTimestamp());
        $this->assertLessThanOrEqual($after->getTimestamp(), $log->createdAt->getTimestamp());
    }

    public function testSearchReturnsOnlyTheOrganizationsRows(): void
    {
        $organizationId = $this->fixtures->organization();
        $otherOrganizationId = $this->fixtures->organization();
        $this->insertLog($organizationId, null, null, '2026-01-01 10:00:00');
        $this->insertLog($otherOrganizationId, null, null, '2026-01-01 10:00:00');

        $result = $this->repository->search($organizationId, null, 1, 20);

        $this->assertCount(1, $result['logs']);
        $this->assertSame(1, $result['totalCount']);
        $this->assertSame($organizationId, $result['logs'][0]->log->organizationId);
    }

    public function testSearchFiltersByIntegrationId(): void
    {
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);
        $otherIntegrationId = $this->fixtures->integration($organizationId);
        $matching = $this->insertLog($organizationId, $integrationId, null, '2026-01-01 10:00:00');
        $this->insertLog($organizationId, $otherIntegrationId, null, '2026-01-01 10:00:01');

        $result = $this->repository->search($organizationId, $integrationId, 1, 20);

        $this->assertCount(1, $result['logs']);
        $this->assertSame(1, $result['totalCount']);
        $this->assertSame($matching, $result['logs'][0]->log->id);
    }

    public function testSearchIntegrationIdFilterMatchesNoneForAnotherOrganization(): void
    {
        $organizationId = $this->fixtures->organization();
        $otherOrganizationId = $this->fixtures->organization();
        $otherIntegrationId = $this->fixtures->integration($otherOrganizationId);
        $this->insertLog($otherOrganizationId, $otherIntegrationId, null, '2026-01-01 10:00:00');

        $result = $this->repository->search($organizationId, $otherIntegrationId, 1, 20);

        $this->assertSame([], $result['logs']);
        $this->assertSame(0, $result['totalCount']);
    }

    public function testSearchIntegrationIdFilterMatchesNoneOnceTheIntegrationIsDeleted(): void
    {
        $organizationId = $this->fixtures->organization();
        $integrationId = $this->fixtures->integration($organizationId);
        $this->insertLog($organizationId, $integrationId, null, '2026-01-01 10:00:00');

        $this->pdo->prepare('DELETE FROM integrations WHERE id = :id')->execute(['id' => $integrationId]);

        $filtered = $this->repository->search($organizationId, $integrationId, 1, 20);
        $unfiltered = $this->repository->search($organizationId, null, 1, 20);

        $this->assertSame([], $filtered['logs']);
        $this->assertCount(1, $unfiltered['logs']);
        $this->assertNull($unfiltered['logs'][0]->log->integrationId);
        $this->assertNull($unfiltered['logs'][0]->integrationSlug);
    }

    public function testSearchOrdersByCreatedAtDescendingWithIdAsTiebreaker(): void
    {
        $organizationId = $this->fixtures->organization();
        $older = $this->insertLog($organizationId, null, null, '2026-01-01 10:00:00');
        $newerSameTimestampFirst = $this->insertLog($organizationId, null, null, '2026-01-01 11:00:00');
        $newerSameTimestampSecond = $this->insertLog($organizationId, null, null, '2026-01-01 11:00:00');

        $result = $this->repository->search($organizationId, null, 1, 20);

        $this->assertSame(
            [$newerSameTimestampSecond, $newerSameTimestampFirst, $older],
            array_map(static fn (IntegrationRequestLogOverview $overview): int => $overview->log->id, $result['logs']),
        );
    }

    public function testSearchPaginatesAndReportsTotalCount(): void
    {
        $organizationId = $this->fixtures->organization();

        for ($i = 0; $i < 5; $i++) {
            $this->insertLog($organizationId, null, null, sprintf('2026-01-01 10:00:%02d', $i));
        }

        $firstPage = $this->repository->search($organizationId, null, 1, 2);
        $secondPage = $this->repository->search($organizationId, null, 2, 2);
        $pastTheEnd = $this->repository->search($organizationId, null, 10, 2);

        $this->assertCount(2, $firstPage['logs']);
        $this->assertCount(2, $secondPage['logs']);
        $this->assertSame([], $pastTheEnd['logs']);
        $this->assertSame(5, $firstPage['totalCount']);
        $this->assertSame(5, $secondPage['totalCount']);
        $this->assertSame(5, $pastTheEnd['totalCount']);
    }

    /**
     * Inserts a log row directly, bypassing create(), so the test controls `created_at`.
     */
    private function insertLog(
        int $organizationId,
        ?int $integrationId,
        ?int $apiTokenId,
        string $createdAt,
        IntegrationRequestLogStatus $status = IntegrationRequestLogStatus::Sent,
    ): int {
        return $this->fixtures->insert('integration_request_logs', [
            'organization_id' => $organizationId,
            'integration_id' => $integrationId,
            'api_token_id' => $apiTokenId ?? $this->fixtures->apiToken($organizationId),
            'recipient' => $this->fixtures->unique('recipient') . '@example.com',
            'status' => $status->value,
            'created_at' => $createdAt,
        ]);
    }
}
