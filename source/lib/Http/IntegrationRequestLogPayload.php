<?php

declare(strict_types=1);

namespace Pidgey\Http;

use JsonSerializable;
use Pidgey\Model\IntegrationRequestLogOverview;

/**
 * The log item of the `/integration-request-logs/search.json` body (see
 * `api/endpoints/pidgey-admin/integration-request-logs.md`). Never carries the organization id,
 * the API token used, or any message content (none is stored).
 */
final readonly class IntegrationRequestLogPayload implements JsonSerializable
{
    /**
     * Wraps a log row.
     *
     * @param IntegrationRequestLogOverview $overview The log row and the integration's current slug.
     */
    public function __construct(private IntegrationRequestLogOverview $overview)
    {
    }

    /**
     * Builds the item.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $log = $this->overview->log;

        return [
            'id' => $log->id,
            'integrationId' => $log->integrationId,
            'integrationSlug' => $this->overview->integrationSlug,
            'to' => $log->recipient,
            'status' => $log->status->value,
            'createdAt' => Timestamp::format($log->createdAt),
        ];
    }
}
