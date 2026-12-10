<?php

declare(strict_types=1);

namespace Pidgey\Http;

/**
 * Field rules of the integration create and update bodies (see
 * `api/endpoints/pidgey-admin/integrations.md#field-rules`).
 *
 * Strings are trimmed and unknown fields (`enabled` included) are dropped. Every message is
 * reported at once, in the order name, slug. Whether a slug is already used is only known when
 * it is inserted: the handler reports SLUG_TAKEN then, alone.
 */
final class IntegrationRules
{
    public const NAME = 'name';

    public const SLUG = 'slug';

    public const SLUG_TAKEN = 'slug is already used in this organization';

    public const SLUG_IMMUTABLE = 'slug cannot be changed';

    private const NAME_MAX_CHARACTERS = 255;

    private const SLUG_MAX_CHARACTERS = 64;

    /**
     * Validates a create body.
     *
     * @param array<string, mixed> $body Decoded request body.
     *
     * @return array{name: string, slug: string}
     *
     * @throws ValidationFailedException When the name or the slug fails a rule.
     */
    public static function forCreate(array $body): array
    {
        $validator = new Validator($body);
        $validator->string(self::NAME)->trim()->notEmpty()->maxLength(self::NAME_MAX_CHARACTERS);
        $validator->string(self::SLUG)->trim()->notEmpty()->maxLength(self::SLUG_MAX_CHARACTERS)->slug();
        $values = $validator->validated();

        return ['name' => (string) $values[self::NAME], 'slug' => (string) $values[self::SLUG]];
    }

    /**
     * Validates an update body. Only the name is writable: a `slug` that is not null is
     * rejected; an absent or null field is not given.
     *
     * @param array<string, mixed> $body Decoded request body.
     *
     * @return string|null The new (trimmed) name, or null when none is given.
     *
     * @throws ValidationFailedException When the name fails a rule or a slug is sent.
     */
    public static function forUpdate(array $body): ?string
    {
        $name = (new FieldRules(self::NAME))->optional()->trim()->notEmpty()->maxLength(self::NAME_MAX_CHARACTERS);
        $errors = $name->errors($body);

        if (($body[self::SLUG] ?? null) !== null) {
            $errors[] = self::SLUG_IMMUTABLE;
        }

        if ($errors !== []) {
            throw new ValidationFailedException($errors);
        }

        return $name->isOmitted($body) ? null : $name->value($body);
    }
}
