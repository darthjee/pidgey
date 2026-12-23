<?php

declare(strict_types=1);

namespace Pidgey\Http;

/**
 * Field rules of the `POST /integration-request-logs/search.json` body (see
 * `api/endpoints/pidgey-admin/integration-request-logs.md#field-rules`).
 *
 * Every field is optional; `null` or absent means "not given" for all three. `page` and
 * `perPage` default to `1` and `20` once validation passes — `IntegerRules` only resolves
 * "given" vs. "not given", so the defaults are applied here. `integrationId` has no default:
 * it is a filter, and "not given" means "no filter".
 */
final class IntegrationRequestLogSearchRules
{
    public const INTEGRATION_ID = 'integrationId';

    public const PAGE = 'page';

    public const PER_PAGE = 'perPage';

    private const DEFAULT_PAGE = 1;

    private const DEFAULT_PER_PAGE = 20;

    private const MIN_PAGE = 1;

    private const MAX_PAGE = PHP_INT_MAX;

    private const MIN_PER_PAGE = 1;

    private const MAX_PER_PAGE = 100;

    private const MIN_INTEGRATION_ID = 1;

    private const MAX_INTEGRATION_ID = PHP_INT_MAX;

    /**
     * Validates the search body.
     *
     * @param array<string, mixed> $body Decoded request body.
     *
     * @return array{integrationId: integer|null, page: integer, perPage: integer}
     *
     * @throws ValidationFailedException When a field fails its rule.
     */
    public static function validate(array $body): array
    {
        $validator = new Validator($body);
        $validator->integer(self::INTEGRATION_ID)
            ->optional()
            ->range(self::MIN_INTEGRATION_ID, self::MAX_INTEGRATION_ID);
        $validator->integer(self::PAGE)->optional()->range(self::MIN_PAGE, self::MAX_PAGE);
        $validator->integer(self::PER_PAGE)->optional()->range(self::MIN_PER_PAGE, self::MAX_PER_PAGE);
        $values = $validator->validated();

        return [
            'integrationId' => isset($values[self::INTEGRATION_ID]) ? (int) $values[self::INTEGRATION_ID] : null,
            'page' => isset($values[self::PAGE]) ? (int) $values[self::PAGE] : self::DEFAULT_PAGE,
            'perPage' => isset($values[self::PER_PAGE]) ? (int) $values[self::PER_PAGE] : self::DEFAULT_PER_PAGE,
        ];
    }
}
