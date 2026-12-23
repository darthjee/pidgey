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
use Pidgey\Model\IntegrationRequestLogStatus;
use Pidgey\Model\Row;
use Pidgey\Repository\IntegrationRequestLogRepository;
use Pidgey\Tests\Support\RepositoryTestCase;

#[CoversClass(IntegrationRequestLogRepository::class)]
#[CoversClass(IntegrationRequestLog::class)]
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
}
