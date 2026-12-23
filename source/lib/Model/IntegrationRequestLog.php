<?php

declare(strict_types=1);

namespace Pidgey\Model;

use DateTimeImmutable;
use LogicException;
use UnexpectedValueException;

/**
 * One `integration_request_logs` row: a single send attempted through `POST /v1/messages`,
 * recorded once its outcome is known. A row is written once and never updated.
 */
final readonly class IntegrationRequestLog
{
    /**
     * Builds the value from its column values.
     *
     * @param integer                     $id             Row id.
     * @param integer                     $organizationId Owning organization.
     * @param integer|null                $integrationId  Integration used, null once it has been deleted.
     * @param integer                     $apiTokenId     API token used.
     * @param string                      $recipient      The `to` address of the attempt.
     * @param IntegrationRequestLogStatus $status         Outcome of the send.
     * @param DateTimeImmutable           $createdAt      When the row was written, in UTC.
     */
    public function __construct(
        public int $id,
        public int $organizationId,
        public ?int $integrationId,
        public int $apiTokenId,
        public string $recipient,
        public IntegrationRequestLogStatus $status,
        public DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * Builds the value from a `FETCH_ASSOC` row keyed by column name.
     *
     * @param array<string, mixed> $row Row holding the id, organization, integration, token,
     *                                  recipient, status and created-at columns.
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
            Row::nullableInt($row, 'integration_id'),
            Row::int($row, 'api_token_id'),
            Row::string($row, 'recipient'),
            Row::enum($row, 'status', IntegrationRequestLogStatus::class),
            Row::dateTime($row, 'created_at'),
        );
    }
}
