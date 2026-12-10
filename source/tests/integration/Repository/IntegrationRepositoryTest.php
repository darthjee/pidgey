<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Repository;

use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\Env;
use Pidgey\Infra\PdoFactory;
use Pidgey\Model\Integration;
use Pidgey\Model\Row;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Tests\Support\RepositoryTestCase;

#[CoversClass(IntegrationRepository::class)]
#[UsesClass(Integration::class)]
#[UsesClass(Row::class)]
#[UsesClass(DatabaseConfig::class)]
#[UsesClass(Env::class)]
#[UsesClass(PdoFactory::class)]
final class IntegrationRepositoryTest extends RepositoryTestCase
{
    private IntegrationRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new IntegrationRepository($this->pdo);
    }

    public function testCreateDefaultStoresAnEnabledDefaultIntegration(): void
    {
        $organizationId = $this->fixtures->organization();

        $integration = $this->repository->createDefault($organizationId);

        $this->assertGreaterThan(0, $integration->id);
        $this->assertSame($organizationId, $integration->organizationId);
        $this->assertSame('default', $integration->slug);
        $this->assertSame('Default', $integration->name);
        $this->assertTrue($integration->enabled);
        $this->assertSame('UTC', $integration->createdAt->getTimezone()->getName());
        $this->assertEquals($integration->createdAt, $integration->updatedAt);
        $this->assertEquals($integration, $this->repository->findDefault($organizationId));
    }

    public function testFindDefaultReturnsNullWhenTheOrganizationHasNone(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->fixtures->integration($organizationId, 'other');
        $this->fixtures->integration(slug: 'default');

        $this->assertNull($this->repository->findDefault($organizationId));
    }

    public function testFindOrCreateDefaultCreatesTheIntegrationOnce(): void
    {
        $organizationId = $this->fixtures->organization();

        $created = $this->repository->findOrCreateDefault($organizationId);
        $found = $this->repository->findOrCreateDefault($organizationId);

        $this->assertSame('default', $created->slug);
        $this->assertSame('Default', $created->name);
        $this->assertTrue($created->enabled);
        $this->assertEquals($created, $found);
        $this->assertSame(1, $this->countIntegrations($organizationId));
    }

    public function testFindOrCreateDefaultLeavesAnExistingIntegrationUnchanged(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->integration($organizationId, 'default', 'Renamed', false);

        $integration = $this->repository->findOrCreateDefault($organizationId);

        $this->assertSame($id, $integration->id);
        $this->assertSame('Renamed', $integration->name);
        $this->assertFalse($integration->enabled);
    }

    public function testLockIdsInOrganizationReturnsOnlyTheOrganizationsOwnIds(): void
    {
        $organizationId = $this->fixtures->organization();
        $first = $this->fixtures->integration($organizationId);
        $second = $this->fixtures->integration($organizationId, enabled: false);
        $this->fixtures->integration($organizationId);
        $foreign = $this->fixtures->integration();

        $found = $this->repository->lockIdsInOrganization(
            $organizationId,
            [$second, $foreign, 0, -1, PHP_INT_MAX, $first],
        );

        $this->assertSame([$first, $second], $found);
    }

    public function testLockIdsInOrganizationFindsNothingForNoIds(): void
    {
        $this->assertSame([], $this->repository->lockIdsInOrganization($this->fixtures->organization(), []));
    }

    public function testTheSameSlugIsAcceptedInTwoOrganizations(): void
    {
        $first = $this->repository->createDefault($this->fixtures->organization());
        $second = $this->repository->createDefault($this->fixtures->organization());

        $this->assertNotSame($first->id, $second->id);
    }

    public function testASecondDefaultInOneOrganizationIsRejected(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->repository->createDefault($organizationId);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('uq_integrations_organization_id_slug');

        $this->repository->createDefault($organizationId);
    }

    private function countIntegrations(int $organizationId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM integrations WHERE organization_id = :id');
        $statement->execute(['id' => $organizationId]);

        return (int) $statement->fetchColumn();
    }
}
