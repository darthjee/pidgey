<?php

declare(strict_types=1);

namespace Pidgey\Http;

use JsonSerializable;
use Pidgey\Model\IntegrationOverview;

/**
 * The integration item of the `/integrations.json` body (see
 * `api/endpoints/pidgey-admin/integrations.md`). Never carries the organization id.
 */
final readonly class IntegrationPayload implements JsonSerializable
{
    /**
     * Wraps an integration.
     *
     * @param IntegrationOverview $overview The integration and its active connection.
     */
    public function __construct(private IntegrationOverview $overview)
    {
    }

    /**
     * Builds the item.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $integration = $this->overview->integration;

        return [
            'id' => $integration->id,
            'slug' => $integration->slug,
            'name' => $integration->name,
            'enabled' => $integration->enabled,
            'activeSmtpConnectionId' => $this->overview->activeSmtpConnectionId,
            'createdAt' => Timestamp::format($integration->createdAt),
            'updatedAt' => Timestamp::format($integration->updatedAt),
        ];
    }
}
