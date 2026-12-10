<?php

declare(strict_types=1);

namespace Pidgey\Auth;

use Pidgey\Model\ApiToken;
use SensitiveParameter;

/**
 * Result of creating an API token: the stored row and its linked integrations, plus the plain
 * token, shown only once.
 */
final readonly class CreatedApiToken
{
    /**
     * @param ApiToken $apiToken     The stored token (digest and prefix only).
     * @param string   $token        The plain token; never stored nor logged.
     * @param array[]  $integrations Linked integrations, ordered by id.
     *
     * @phpstan-param list<array{id: int, slug: string, name: string}> $integrations
     */
    public function __construct(
        public ApiToken $apiToken,
        #[SensitiveParameter] public string $token,
        public array $integrations,
    ) {
    }

    /**
     * Hides the plain token from `var_dump` / `print_r`.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['apiToken' => $this->apiToken, 'integrations' => $this->integrations];
    }
}
