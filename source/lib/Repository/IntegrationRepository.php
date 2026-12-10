<?php

declare(strict_types=1);

namespace Pidgey\Repository;

use LogicException;
use PDO;
use PDOException;
use Pidgey\Model\Integration;
use Pidgey\Model\IntegrationOverview;

/**
 * Reads and writes the `integrations` table. Every query is scoped by organization.
 */
final class IntegrationRepository
{
    /** Slug of the integration every organization has. */
    public const DEFAULT_SLUG = 'default';

    /** Display name the default integration is created with. */
    public const DEFAULT_NAME = 'Default';

    private const COLUMNS = 'id, organization_id, slug, name, enabled, created_at, updated_at';

    private const INSERT_DEFAULT = 'INSERT INTO integrations (organization_id, slug, name, enabled)'
        . ' VALUES (:organization_id, :slug, :name, TRUE)';

    /**
     * Creates the repository on the request's connection.
     *
     * @param PDO $pdo Connection to the application database.
     */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Inserts the default integration of a new organization, enabled.
     *
     * @param integer $organizationId Owning organization.
     *
     * @return Integration
     *
     * @throws PDOException   When the statement fails, e.g. the organization already has one.
     * @throws LogicException When the inserted row cannot be read back.
     */
    public function createDefault(int $organizationId): Integration
    {
        $this->insertDefault(self::INSERT_DEFAULT, $organizationId);

        return $this->readBackDefault($organizationId);
    }

    /**
     * Finds the default integration of an organization.
     *
     * @param integer $organizationId Owning organization.
     *
     * @return Integration|null Null when the organization has none.
     *
     * @throws PDOException When the statement fails.
     */
    public function findDefault(int $organizationId): ?Integration
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM integrations'
            . ' WHERE organization_id = :organization_id AND slug = :slug',
        );
        $statement->execute(['organization_id' => $organizationId, 'slug' => self::DEFAULT_SLUG]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : Integration::fromRow($row);
    }

    /**
     * Lists the integrations of an organization in ascending id order, each with the id of its
     * active SMTP connection (at most one, by the unique `active_integration_id`).
     *
     * @param integer $organizationId Organization the integrations belong to.
     *
     * @return list<IntegrationOverview> Empty when the organization has none.
     *
     * @throws PDOException When the statement fails.
     */
    public function listByOrganization(int $organizationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT i.id, i.organization_id, i.slug, i.name, i.enabled, i.created_at, i.updated_at,'
            . ' c.id AS active_smtp_connection_id FROM integrations i'
            . ' LEFT JOIN smtp_connections c ON c.active_integration_id = i.id'
            . ' WHERE i.organization_id = :organization_id ORDER BY i.id',
        );
        $statement->execute(['organization_id' => $organizationId]);

        return array_map(
            static fn (array $row): IntegrationOverview => IntegrationOverview::fromRow($row),
            $statement->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    /**
     * Returns which of the ids are integrations of the organization, locking those rows
     * `FOR SHARE`, so they cannot be deleted before the caller's transaction ends; run it inside
     * one.
     *
     * The organization index is forced, so rows of other organizations are neither read nor
     * locked. `name` is selected although unused: a shared lock read answered by the index alone
     * would leave the row itself unlocked.
     *
     * @param integer $organizationId Organization the integrations must belong to.
     * @param int[]   $ids            Integration ids to look for.
     *
     * @phpstan-param list<int> $ids
     *
     * @return list<int> The ids found, in ascending order.
     *
     * @throws PDOException When the statement fails.
     */
    public function lockIdsInOrganization(int $organizationId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $statement = $this->pdo->prepare(
            'SELECT id, name FROM integrations FORCE INDEX (ix_integrations_organization_id)'
            . ' WHERE organization_id = ? AND id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')'
            . ' ORDER BY id FOR SHARE',
        );

        foreach ([$organizationId, ...$ids] as $position => $value) {
            $statement->bindValue($position + 1, $value, PDO::PARAM_INT);
        }

        $statement->execute();

        return array_map(intval(...), $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Returns the default integration of an organization, creating it when missing. Safe under
     * concurrency through the unique `(organization_id, slug)`; an existing row is not changed.
     *
     * Temporary fallback for organizations registered by the previous release during the S1
     * deploy window (epic #311); S2 removes it after its backfill re-run.
     *
     * @param integer $organizationId Owning organization.
     *
     * @return Integration
     *
     * @throws PDOException   When a statement fails.
     * @throws LogicException When the row cannot be read back.
     */
    public function findOrCreateDefault(int $organizationId): Integration
    {
        $this->insertDefault(self::INSERT_DEFAULT . ' ON DUPLICATE KEY UPDATE id = id', $organizationId);

        return $this->readBackDefault($organizationId);
    }

    /**
     * Runs one of the default integration inserts.
     *
     * @param string  $sql            Insert statement with the three named parameters.
     * @param integer $organizationId Owning organization.
     *
     * @return void
     *
     * @throws PDOException When the statement fails.
     */
    private function insertDefault(string $sql, int $organizationId): void
    {
        $this->pdo->prepare($sql)->execute([
            'organization_id' => $organizationId,
            'slug' => self::DEFAULT_SLUG,
            'name' => self::DEFAULT_NAME,
        ]);
    }

    /**
     * Reads the default integration that was just ensured.
     *
     * @param integer $organizationId Owning organization.
     *
     * @return Integration
     *
     * @throws PDOException   When the statement fails.
     * @throws LogicException When the organization has no default integration.
     */
    private function readBackDefault(int $organizationId): Integration
    {
        return $this->findDefault($organizationId) ?? throw new LogicException(
            "The default integration of organization {$organizationId} cannot be read back.",
        );
    }
}
