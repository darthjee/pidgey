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

    /**
     * Most ids one lookup can take: MySQL binds at most 65,535 placeholders per statement, and
     * one of them is the organization id.
     */
    public const MAX_LOOKUP_IDS = 65534;

    private const COLUMNS = 'id, organization_id, slug, name, enabled, created_at, updated_at';

    private const OVERVIEW = 'SELECT i.id, i.organization_id, i.slug, i.name, i.enabled, i.created_at,'
        . ' i.updated_at, c.id AS active_smtp_connection_id FROM integrations i'
        . ' LEFT JOIN smtp_connections c ON c.active_integration_id = i.id'
        . ' WHERE i.organization_id = :organization_id';

    private const DUPLICATE_ENTRY = 1062;

    private const SLUG_INDEX = 'uq_integrations_organization_id_slug';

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
        $this->pdo->prepare(
            'INSERT INTO integrations (organization_id, slug, name, enabled)'
            . ' VALUES (:organization_id, :slug, :name, TRUE)',
        )->execute([
            'organization_id' => $organizationId,
            'slug' => self::DEFAULT_SLUG,
            'name' => self::DEFAULT_NAME,
        ]);

        return $this->requireDefault($organizationId);
    }

    /**
     * Inserts an integration, enabled, unless the organization already uses the slug.
     *
     * The unique index on the organization and slug decides concurrent creations: the loser
     * gets null, like any later creation with a used slug.
     *
     * @param integer $organizationId Owning organization.
     * @param string  $slug           Validated slug.
     * @param string  $name           Display name.
     *
     * @return Integration|null Null when the slug is already used in the organization.
     *
     * @throws PDOException   When the statement fails for another reason.
     * @throws LogicException When the inserted row cannot be read back.
     */
    public function create(int $organizationId, string $slug, string $name): ?Integration
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO integrations (organization_id, slug, name, enabled)'
            . ' VALUES (:organization_id, :slug, :name, TRUE)',
        );

        try {
            $statement->execute(['organization_id' => $organizationId, 'slug' => $slug, 'name' => $name]);
        } catch (PDOException $exception) {
            if (
                ($exception->errorInfo[1] ?? null) !== self::DUPLICATE_ENTRY
                || !str_contains($exception->getMessage(), self::SLUG_INDEX)
            ) {
                throw $exception;
            }

            return null;
        }

        $id = (int) $this->pdo->lastInsertId();

        return $this->findOverview($organizationId, $id)?->integration
            ?? throw new LogicException("Integration {$id} was inserted but cannot be read back.");
    }

    /**
     * Finds one integration of an organization with the id of its active SMTP connection.
     *
     * @param integer $organizationId Organization the integration must belong to.
     * @param integer $id             Primary key.
     *
     * @return IntegrationOverview|null Null when no integration of this organization has this id.
     *
     * @throws PDOException When the statement fails.
     */
    public function findOverview(int $organizationId, int $id): ?IntegrationOverview
    {
        $statement = $this->pdo->prepare(self::OVERVIEW . ' AND i.id = :id');
        $statement->execute(['organization_id' => $organizationId, 'id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : IntegrationOverview::fromRow($row);
    }

    /**
     * Locks one integration of an organization exclusively (`FOR UPDATE`) and reads it; must run
     * inside a transaction, which holds the lock until it ends.
     *
     * @param integer $organizationId Organization the integration must belong to.
     * @param integer $id             Primary key.
     *
     * @return Integration|null Null when no integration of this organization has this id.
     *
     * @throws PDOException When the statement fails.
     */
    public function lockForUpdate(int $organizationId, int $id): ?Integration
    {
        return $this->lock($organizationId, $id, 'FOR UPDATE');
    }

    /**
     * Locks one integration of an organization shared (`FOR SHARE`) and reads it, so it cannot
     * be deleted before the caller's transaction ends; run it inside one.
     *
     * @param integer $organizationId Organization the integration must belong to.
     * @param integer $id             Primary key.
     *
     * @return Integration|null Null when no integration of this organization has this id.
     *
     * @throws PDOException When the statement fails.
     */
    public function lockForShare(int $organizationId, int $id): ?Integration
    {
        return $this->lock($organizationId, $id, 'FOR SHARE');
    }

    /**
     * Changes the display name of one integration.
     *
     * @param integer $organizationId Organization the integration must belong to.
     * @param integer $id             Primary key.
     * @param string  $name           New display name.
     *
     * @return void
     *
     * @throws PDOException When the statement fails.
     */
    public function rename(int $organizationId, int $id, string $name): void
    {
        $this->pdo->prepare(
            'UPDATE integrations SET name = :name WHERE organization_id = :organization_id AND id = :id',
        )->execute(['name' => $name, 'organization_id' => $organizationId, 'id' => $id]);
    }

    /**
     * Turns one integration on or off: a single-row update.
     *
     * @param integer $organizationId Organization the integration must belong to.
     * @param integer $id             Primary key.
     * @param boolean $enabled        New value.
     *
     * @return void
     *
     * @throws PDOException When the statement fails.
     */
    public function setEnabled(int $organizationId, int $id, bool $enabled): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE integrations SET enabled = :enabled WHERE organization_id = :organization_id AND id = :id',
        );
        $statement->bindValue('enabled', $enabled, PDO::PARAM_BOOL);
        $statement->bindValue('organization_id', $organizationId, PDO::PARAM_INT);
        $statement->bindValue('id', $id, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * Deletes one integration. Its SMTP connections and token links must be gone already.
     *
     * @param integer $organizationId Organization the integration must belong to.
     * @param integer $id             Primary key.
     *
     * @return void
     *
     * @throws PDOException When the statement fails, e.g. rows still reference it.
     */
    public function delete(int $organizationId, int $id): void
    {
        $this->pdo->prepare('DELETE FROM integrations WHERE organization_id = :organization_id AND id = :id')
            ->execute(['organization_id' => $organizationId, 'id' => $id]);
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
        $statement = $this->pdo->prepare(self::OVERVIEW . ' ORDER BY i.id');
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
     * @param int[]   $ids            Integration ids to look for, at most MAX_LOOKUP_IDS.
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
     * Returns the default integration of an organization that must have one: every organization
     * gets it at registration (older ones by the backfill migrations), and none can be deleted.
     *
     * @param integer $organizationId Owning organization.
     *
     * @return Integration
     *
     * @throws PDOException   When the statement fails.
     * @throws LogicException When the organization has no default integration.
     */
    public function requireDefault(int $organizationId): Integration
    {
        return $this->findDefault($organizationId) ?? throw new LogicException(
            "Organization {$organizationId} has no default integration.",
        );
    }

    /**
     * Locks and reads one integration. The organization index is used, as in
     * lockIdsInOrganization(), so that every locking read takes the index entry before the row
     * and a deletion cannot deadlock with a token creation. `name` makes the read reach the row.
     *
     * @param integer $organizationId Organization the integration must belong to.
     * @param integer $id             Primary key.
     * @param string  $clause         `FOR UPDATE` or `FOR SHARE`.
     *
     * @return Integration|null
     *
     * @throws PDOException When the statement fails.
     */
    private function lock(int $organizationId, int $id, string $clause): ?Integration
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM integrations FORCE INDEX (ix_integrations_organization_id)'
            . ' WHERE organization_id = :organization_id AND id = :id ' . $clause,
        );
        $statement->execute(['organization_id' => $organizationId, 'id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : Integration::fromRow($row);
    }
}
