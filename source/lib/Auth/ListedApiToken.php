<?php

declare(strict_types=1);

namespace Pidgey\Auth;

use Pidgey\Model\ApiToken;

/**
 * A stored API token with the integrations it is linked to.
 */
final readonly class ListedApiToken
{
    /**
     * Builds the entry.
     *
     * @param ApiToken $apiToken     The stored token (digest and prefix only).
     * @param array[]  $integrations Linked integrations, ordered by id.
     *
     * @phpstan-param list<array{id: int, slug: string, name: string}> $integrations
     */
    public function __construct(
        public ApiToken $apiToken,
        public array $integrations,
    ) {
    }
}
