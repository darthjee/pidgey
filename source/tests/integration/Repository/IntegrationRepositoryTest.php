<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Repository;

use LogicException;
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

    public function testRequireDefaultReturnsTheOrganizationsDefaultIntegration(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->integration($organizationId, 'default', 'Renamed', false);

        $this->assertSame($id, $this->repository->requireDefault($organizationId)->id);
    }

    public function testRequireDefaultThrowsWhenTheOrganizationHasNone(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->fixtures->integration(slug: 'default');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Organization {$organizationId} has no default integration.");

        $this->repository->requireDefault($organizationId);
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

    public function testLockIdsInOrganizationTakesAsManyIdsAsItsLimit(): void
    {
        $organizationId = $this->fixtures->organization();
        $own = $this->fixtures->integration($organizationId);
        $ids = range($own, $own + IntegrationRepository::MAX_LOOKUP_IDS - 1);

        $this->assertSame([$own], $this->repository->lockIdsInOrganization($organizationId, $ids));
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
}
