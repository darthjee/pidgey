<?php

declare(strict_types=1);

namespace Pidgey\Http;

/**
 * Field rules of the API token create body (see
 * `api/endpoints/pidgey-admin/api-tokens.md`).
 *
 * Every failed shape rule is reported at once, in the order name, scopes, integrationIds.
 * INTEGRATION_IDS_INVALID is checked only once the whole body's shape is valid, so it is always
 * the only detail: an empty list here, and an id that is not an integration of the organization
 * in `Pidgey\Auth\ApiTokens`.
 */
final class ApiTokenRules
{
    public const NAME = 'name';

    public const SCOPES = 'scopes';

    public const SCOPES_EMPTY = 'scopes should not be empty';

    public const SCOPES_NOT_ARRAY = 'scopes must be an array';

    public const SCOPES_UNKNOWN = 'each value in scopes must be one of the following values: send';

    public const INTEGRATION_IDS = 'integrationIds';

    public const INTEGRATION_IDS_NOT_ARRAY = 'integrationIds must be an array';

    public const INTEGRATION_IDS_NOT_INTEGER = 'each value in integrationIds must be an integer';

    /** Shared by an empty list and any id that is not usable, so foreign ids cannot be probed. */
    public const INTEGRATION_IDS_INVALID = "integrationIds must be a non-empty list of the organization's integrations";

    private const KNOWN_SCOPES = ['send'];

    private const MAX_CHARACTERS = 255;

    /**
     * Validates a create body. Extra keys are ignored.
     *
     * @param array<string, mixed> $body Decoded request body.
     *
     * @return array{name: string, scopes: list<string>, integrationIds: list<int>}
     *
     * @throws ValidationFailedException When the name, the scopes or the integration ids fail a
     *                                   rule, or the integration ids are an empty list.
     */
    public static function forCreate(array $body): array
    {
        $name = (new FieldRules(self::NAME))->trim()->notEmpty()->maxLength(self::MAX_CHARACTERS);
        $scopes = $body[self::SCOPES] ?? null;
        $integrationIds = $body[self::INTEGRATION_IDS] ?? null;
        $errors = [
            ...$name->errors($body),
            ...self::scopeErrors($scopes),
            ...self::integrationIdErrors($integrationIds),
        ];

        if ($errors !== [] || !is_array($scopes) || !is_array($integrationIds)) {
            throw new ValidationFailedException($errors);
        }

        if ($integrationIds === []) {
            throw new ValidationFailedException([self::INTEGRATION_IDS_INVALID]);
        }

        /**
         * @var list<string> $scopes
         * @var list<int>    $integrationIds
         */
        return [
            'name' => $name->value($body),
            'scopes' => array_values(array_unique($scopes)),
            'integrationIds' => array_values(array_unique($integrationIds)),
        ];
    }

    /**
     * Returns the messages of the scopes value.
     *
     * @param mixed $scopes The `scopes` value of the body, null when missing.
     *
     * @return list<string>
     */
    private static function scopeErrors(mixed $scopes): array
    {
        if (!is_array($scopes) || !array_is_list($scopes)) {
            return [self::SCOPES_NOT_ARRAY];
        }

        if ($scopes === []) {
            return [self::SCOPES_EMPTY];
        }

        foreach ($scopes as $scope) {
            if (!is_string($scope) || !in_array($scope, self::KNOWN_SCOPES, true)) {
                return [self::SCOPES_UNKNOWN];
            }
        }

        return [];
    }

    /**
     * Returns the messages of the shape of the integration ids value.
     *
     * @param mixed $integrationIds The `integrationIds` value of the body, null when missing.
     *
     * @return list<string>
     */
    private static function integrationIdErrors(mixed $integrationIds): array
    {
        if (!is_array($integrationIds) || !array_is_list($integrationIds)) {
            return [self::INTEGRATION_IDS_NOT_ARRAY];
        }

        foreach ($integrationIds as $integrationId) {
            if (!is_int($integrationId)) {
                return [self::INTEGRATION_IDS_NOT_INTEGER];
            }
        }

        return [];
    }
}
