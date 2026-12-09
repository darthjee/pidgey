<?php

declare(strict_types=1);

namespace Pidgey\Model;

use DateTimeImmutable;
use LogicException;
use UnexpectedValueException;

/**
 * A row of the `integrations` table: a named sender of an organization.
 */
final readonly class Integration
{
    /**
     * Builds the entity from its column values.
     *
     * @param integer           $id             Primary key.
     * @param integer           $organizationId Owning organization.
     * @param string            $slug           Stable public name, unique in the organization.
     * @param string            $name           Display name.
     * @param boolean           $enabled        Whether the integration is on.
     * @param DateTimeImmutable $createdAt      Creation time, in UTC.
     * @param DateTimeImmutable $updatedAt      Last update time, in UTC.
     */
    public function __construct(
        public int $id,
        public int $organizationId,
        public string $slug,
        public string $name,
        public bool $enabled,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Builds the entity from a `FETCH_ASSOC` row keyed by column name.
     *
     * @param array<string, mixed> $row Row holding every column of the table.
     *
     * @return self
     *
     * @throws LogicException           When a column is missing.
     * @throws UnexpectedValueException When a value has the wrong shape.
     */
    public static function fromRow(array $row): self
    {
        return new self(
            Row::int($row, 'id'),
            Row::int($row, 'organization_id'),
            Row::string($row, 'slug'),
            Row::string($row, 'name'),
            Row::bool($row, 'enabled'),
            Row::dateTime($row, 'created_at'),
            Row::dateTime($row, 'updated_at'),
        );
    }
}
