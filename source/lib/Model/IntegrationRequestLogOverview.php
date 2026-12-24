<?php

declare(strict_types=1);

namespace Pidgey\Model;

use LogicException;
use UnexpectedValueException;

/**
 * An integration request log row together with the integration's current slug: the read shape
 * of the integration request log list.
 */
final readonly class IntegrationRequestLogOverview
{
    /**
     * Builds the read model.
     *
     * @param IntegrationRequestLog $log             The log row.
     * @param string|null           $integrationSlug The integration's current slug, or null when
     *                                                it has been deleted (or the log has none).
     */
    public function __construct(
        public IntegrationRequestLog $log,
        public ?string $integrationSlug,
    ) {
    }

    /**
     * Builds it from a `FETCH_ASSOC` row holding every `integration_request_logs` column and
     * `integration_slug` from the joined `integrations` table.
     *
     * @param array<string, mixed> $row Joined row.
     *
     * @return self
     *
     * @throws LogicException           When a column is missing.
     * @throws UnexpectedValueException When a value has the wrong shape.
     */
    public static function fromRow(array $row): self
    {
        return new self(IntegrationRequestLog::fromRow($row), Row::nullableString($row, 'integration_slug'));
    }
}
