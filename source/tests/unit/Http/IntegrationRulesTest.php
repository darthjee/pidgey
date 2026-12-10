<?php

declare(strict_types=1);

namespace Pidgey\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Pidgey\Http\FieldRules;
use Pidgey\Http\HttpException;
use Pidgey\Http\IntegrationRules;
use Pidgey\Http\ValidationFailedException;
use Pidgey\Http\Validator;

#[CoversClass(IntegrationRules::class)]
#[CoversClass(FieldRules::class)]
#[UsesClass(Validator::class)]
#[UsesClass(HttpException::class)]
#[UsesClass(ValidationFailedException::class)]
final class IntegrationRulesTest extends TestCase
{
    private const FORMAT = 'slug must contain only lowercase letters, digits and hyphens';

    public function testCreateReturnsTheTrimmedNameAndSlugAndDropsOtherFields(): void
    {
        $this->assertSame(
            ['name' => 'Invoices', 'slug' => 'invoices-2'],
            IntegrationRules::forCreate(['name' => ' Invoices ', 'slug' => ' invoices-2 ', 'enabled' => false]),
        );
    }

    public function testCreateAcceptsTheLongestNameAndSlug(): void
    {
        $body = ['name' => str_repeat('é', 255), 'slug' => str_repeat('a', 64)];

        $this->assertSame($body, IntegrationRules::forCreate($body));
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidCreateBodies(): array
    {
        return [
            'empty body' => [[], ['name should not be empty', 'slug should not be empty']],
            'blank' => [['name' => ' ', 'slug' => '  '], ['name should not be empty', 'slug should not be empty']],
            'not strings' => [['name' => 1, 'slug' => []], ['name must be a string', 'slug must be a string']],
            'name too long' => [
                ['name' => str_repeat('a', 256), 'slug' => 'ok'],
                ['name must be shorter than or equal to 255 characters'],
            ],
            'slug of 65 characters' => [
                ['name' => 'n', 'slug' => str_repeat('a', 65)],
                ['slug must be shorter than or equal to 64 characters'],
            ],
            'long and malformed slug' => [
                ['name' => 'n', 'slug' => str_repeat('A', 65)],
                ['slug must be shorter than or equal to 64 characters', self::FORMAT],
            ],
            'upper case' => [['name' => 'n', 'slug' => 'Invoices'], [self::FORMAT]],
            'underscore' => [['name' => 'n', 'slug' => 'in_voices'], [self::FORMAT]],
            'space' => [['name' => 'n', 'slug' => 'in voices'], [self::FORMAT]],
            'inner line break' => [['name' => 'n', 'slug' => "in\nvoices"], [self::FORMAT]],
            'non-ASCII' => [['name' => 'n', 'slug' => 'invoicés'], [self::FORMAT]],
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $messages
     */
    #[DataProvider('invalidCreateBodies')]
    public function testCreateReportsEveryMessage(array $body, array $messages): void
    {
        $this->assertSame($messages, self::failure(static fn () => IntegrationRules::forCreate($body)));
    }

    public function testUpdateReturnsTheTrimmedName(): void
    {
        $this->assertSame('Renamed', IntegrationRules::forUpdate(['name' => ' Renamed ', 'enabled' => false]));
    }

    public function testUpdateTreatsAbsentOrNullFieldsAsNotGiven(): void
    {
        $this->assertNull(IntegrationRules::forUpdate([]));
        $this->assertNull(IntegrationRules::forUpdate(['name' => null, 'slug' => null]));
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidUpdateBodies(): array
    {
        return [
            'blank name' => [['name' => ' '], ['name should not be empty']],
            'slug' => [['slug' => 'other'], [IntegrationRules::SLUG_IMMUTABLE]],
            'empty slug' => [['slug' => ''], [IntegrationRules::SLUG_IMMUTABLE]],
            'non-string slug' => [['slug' => false], [IntegrationRules::SLUG_IMMUTABLE]],
            'both' => [
                ['name' => 5, 'slug' => 'other'],
                ['name must be a string', IntegrationRules::SLUG_IMMUTABLE],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $messages
     */
    #[DataProvider('invalidUpdateBodies')]
    public function testUpdateReportsEveryMessage(array $body, array $messages): void
    {
        $this->assertSame($messages, self::failure(static fn () => IntegrationRules::forUpdate($body)));
    }

    /**
     * @return list<string>
     */
    private static function failure(callable $call): array
    {
        try {
            $call();
        } catch (ValidationFailedException $exception) {
            return $exception->details();
        }

        self::fail('Expected a validation failure.');
    }
}
