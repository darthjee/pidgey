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
use Pidgey\Model\IntegrationOverview;
use Pidgey\Model\Row;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Tests\Support\RepositoryTestCase;

#[CoversClass(IntegrationRepository::class)]
#[UsesClass(Integration::class)]
#[UsesClass(IntegrationOverview::class)]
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

    public function testCreateStoresAnEnabledIntegration(): void
    {
        $organizationId = $this->fixtures->organization();

        $integration = $this->repository->create($organizationId, 'invoices', 'Invoices');

        $this->assertNotNull($integration);
        $this->assertSame($organizationId, $integration->organizationId);
        $this->assertSame('invoices', $integration->slug);
        $this->assertSame('Invoices', $integration->name);
        $this->assertTrue($integration->enabled);
        $overview = $this->repository->findOverview($organizationId, $integration->id);
        $this->assertEquals($integration, $overview?->integration);
    }

    public function testCreateReturnsNullForASlugOfTheOrganizationEvenDisabled(): void
    {
        $organizationId = $this->fixtures->organization();
        $this->fixtures->integration($organizationId, 'invoices', enabled: false);

        $this->assertNull($this->repository->create($organizationId, 'invoices', 'Again'));
        $this->assertNotNull($this->repository->create($this->fixtures->organization(), 'invoices', 'Elsewhere'));
    }

    public function testCreateRethrowsAnyOtherFailure(): void
    {
        $organizationId = $this->fixtures->organization();

        $this->expectException(PDOException::class);

        $this->repository->create($organizationId + 1000000, 'invoices', 'Orphan');
    }

    public function testFindOverviewCarriesTheActiveConnection(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->integration($organizationId);
        $this->assertNull($this->repository->findOverview($organizationId, $id)?->activeSmtpConnectionId);
        $this->fixtures->smtpConnection(integrationId: $id);
        $active = $this->fixtures->smtpConnection(active: true, integrationId: $id);

        $this->assertSame($active, $this->repository->findOverview($organizationId, $id)?->activeSmtpConnectionId);
    }

    public function testReadsAndLocksIgnoreUnknownAndForeignIntegrations(): void
    {
        $organizationId = $this->fixtures->organization();
        $own = $this->fixtures->integration($organizationId);
        $foreign = $this->fixtures->integration();

        foreach ([$foreign, $own + 1000000] as $id) {
            $this->assertNull($this->repository->findOverview($organizationId, $id));
            $this->assertNull($this->repository->lockForUpdate($organizationId, $id));
            $this->assertNull($this->repository->lockForShare($organizationId, $id));
        }

        $this->assertSame($own, $this->repository->lockForUpdate($organizationId, $own)?->id);
        $this->assertSame($own, $this->repository->lockForShare($organizationId, $own)?->id);
    }

    public function testWritesAreScopedToTheOrganization(): void
    {
        $organizationId = $this->fixtures->organization();
        $foreignOrganizationId = $this->fixtures->organization();
        $foreign = $this->fixtures->integration($foreignOrganizationId, name: 'Foreign');

        $this->repository->rename($organizationId, $foreign, 'Hijacked');
        $this->repository->setEnabled($organizationId, $foreign, false);
        $this->repository->delete($organizationId, $foreign);

        $integration = $this->repository->findOverview($foreignOrganizationId, $foreign)?->integration;
        $this->assertSame('Foreign', $integration?->name);
        $this->assertTrue($integration->enabled);
    }

    public function testRenameSetEnabledAndDelete(): void
    {
        $organizationId = $this->fixtures->organization();
        $id = $this->fixtures->integration($organizationId);

        $this->repository->rename($organizationId, $id, 'Renamed');
        $this->repository->setEnabled($organizationId, $id, false);

        $integration = $this->repository->findOverview($organizationId, $id)?->integration;
        $this->assertSame('Renamed', $integration?->name);
        $this->assertFalse($integration->enabled);

        $this->repository->setEnabled($organizationId, $id, true);
        $this->assertTrue($this->repository->findOverview($organizationId, $id)?->integration->enabled);

        $this->repository->delete($organizationId, $id);
        $this->assertNull($this->repository->findOverview($organizationId, $id));
    }
}
