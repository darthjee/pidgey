<?php

declare(strict_types=1);

namespace Pidgey\Model;

use LogicException;
use UnexpectedValueException;

/**
 * An integration together with the id of its active SMTP connection: the read shape of the
 * integration list.
 */
final readonly class IntegrationOverview
{
    /**
     * Builds the read model.
     *
     * @param Integration  $integration            The integration row.
     * @param integer|null $activeSmtpConnectionId Its active connection, or null when it has none.
     */
    public function __construct(
        public Integration $integration,
        public ?int $activeSmtpConnectionId,
    ) {
    }

    /**
     * Builds it from a `FETCH_ASSOC` row holding every `integrations` column and
     * `active_smtp_connection_id`.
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
        return new self(Integration::fromRow($row), Row::nullableInt($row, 'active_smtp_connection_id'));
    }
}
