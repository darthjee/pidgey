<?php

declare(strict_types=1);

namespace Pidgey\Tests\Support;

use Pidgey\Model\SmtpConnection;
use Pidgey\Repository\SmtpConnectionRepository;

/**
 * Base class for the `findSendableForToken()` tests: one organization with one API token.
 */
abstract class SendableConnectionTestCase extends RepositoryTestCase
{
    protected SmtpConnectionRepository $repository;

    protected int $organizationId;

    protected int $tokenId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new SmtpConnectionRepository($this->pdo);
        $this->organizationId = $this->fixtures->organization();
        $this->tokenId = $this->fixtures->apiToken(organizationId: $this->organizationId);
    }

    protected function resolve(?string $slug = null): ?SmtpConnection
    {
        return $this->repository->findSendableForToken($this->tokenId, $this->organizationId, $slug);
    }

    /**
     * An integration of the organization, linked to the token.
     */
    protected function linkedIntegration(?string $slug = null, bool $enabled = true): int
    {
        $integrationId = $this->fixtures->integration($this->organizationId, slug: $slug, enabled: $enabled);
        $this->fixtures->apiTokenIntegration($this->tokenId, $integrationId);

        return $integrationId;
    }

    protected function activeConnection(int $integrationId): int
    {
        return $this->fixtures->smtpConnection(
            organizationId: $this->organizationId,
            active: true,
            integrationId: $integrationId,
        );
    }

    /**
     * A second active connection for the organization's integrations. The schema still allows one
     * active connection per `smtp_connections.organization_id`, so the row is stored under a
     * throwaway organization; resolution takes the organization from the integration.
     */
    protected function activeConnectionBesideAnother(int $integrationId): int
    {
        return $this->fixtures->smtpConnection(active: true, integrationId: $integrationId);
    }
}
