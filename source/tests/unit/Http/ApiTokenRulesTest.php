<?php

declare(strict_types=1);

namespace Pidgey\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Pidgey\Http\ApiTokenRules;
use Pidgey\Http\FieldRules;
use Pidgey\Http\HttpException;
use Pidgey\Http\ValidationFailedException;

#[CoversClass(ApiTokenRules::class)]
#[UsesClass(FieldRules::class)]
#[UsesClass(ValidationFailedException::class)]
#[UsesClass(HttpException::class)]
final class ApiTokenRulesTest extends TestCase
{
    public function testTrimsTheNameAndKeepsTheScopes(): void
    {
        $this->assertSame(
            ['name' => 'Moria', 'scopes' => ['send'], 'integrationIds' => [3, 7]],
            ApiTokenRules::forCreate(
                ['name' => ' Moria ', 'scopes' => ['send'], 'integrationIds' => [3, 7], 'extra' => 1],
            ),
        );
    }

    public function testAccepts255MultibyteCharacters(): void
    {
        $name = str_repeat('é', 255);

        $this->assertSame($name, ApiTokenRules::forCreate(self::body(['name' => $name]))['name']);
    }

    public function testDeduplicatesScopes(): void
    {
        $this->assertSame(
            ['send'],
            ApiTokenRules::forCreate(self::body(['scopes' => ['send', 'send']]))['scopes'],
        );
    }

    public function testDeduplicatesIntegrationIdsKeepingTheirOrder(): void
    {
        $this->assertSame(
            [7, 3],
            ApiTokenRules::forCreate(self::body(['integrationIds' => [7, 3, 7]]))['integrationIds'],
        );
    }

    public function testLeavesUnusableIntegrationIdsToTheExistenceCheck(): void
    {
        $this->assertSame(
            [0, -1, PHP_INT_MAX],
            ApiTokenRules::forCreate(self::body(['integrationIds' => [0, -1, PHP_INT_MAX]]))['integrationIds'],
        );
    }

    #[DataProvider('invalidIntegrationIds')]
    public function testRejectsInvalidIntegrationIds(mixed $integrationIds, string $message): void
    {
        $this->assertSame([$message], $this->detailsOf(self::body(['integrationIds' => $integrationIds])));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidIntegrationIds(): array
    {
        $notArray = 'integrationIds must be an array';
        $notInteger = 'each value in integrationIds must be an integer';

        return [
            'null' => [null, $notArray],
            'integer' => [3, $notArray],
            'string' => ['3', $notArray],
            'boolean' => [true, $notArray],
            'object' => [['x' => 3], $notArray],
            'non-list' => [[1 => 3], $notArray],
            'numeric string element' => [['3'], $notInteger],
            'float without fraction' => [[3.0], $notInteger],
            'huge number decoded as float' => [[1.0e30], $notInteger],
            'boolean element' => [[true], $notInteger],
            'null element' => [[null], $notInteger],
            'nested element' => [[[3]], $notInteger],
            'one bad element' => [[3, '7'], $notInteger],
            'empty' => [[], "integrationIds must be a non-empty list of the organization's integrations"],
        ];
    }

    public function testRejectsMissingIntegrationIds(): void
    {
        $this->assertSame(
            [ApiTokenRules::INTEGRATION_IDS_NOT_ARRAY],
            $this->detailsOf(['name' => 'a', 'scopes' => ['send']]),
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidNames')]
    public function testRejectsInvalidNames(array $body): void
    {
        $this->assertSame(
            [$this->messageOf($body)],
            $this->detailsOf($body + ['scopes' => ['send'], 'integrationIds' => [1]]),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidNames(): array
    {
        return [
            'blank' => [['name' => '   ']],
            'missing' => [[]],
            'integer' => [['name' => 42]],
            'null' => [['name' => null]],
            'array' => [['name' => []]],
            'too long' => [['name' => str_repeat('a', 256)]],
        ];
    }

    #[DataProvider('invalidScopes')]
    public function testRejectsInvalidScopes(mixed $scopes, string $message): void
    {
        $this->assertSame([$message], $this->detailsOf(self::body(['scopes' => $scopes])));
    }

    public function testRejectsMissingScopes(): void
    {
        $this->assertSame(
            [ApiTokenRules::SCOPES_NOT_ARRAY],
            $this->detailsOf(['name' => 'a', 'integrationIds' => [1]]),
        );
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidScopes(): array
    {
        return [
            'string' => ['send', ApiTokenRules::SCOPES_NOT_ARRAY],
            'object' => [['0' => 'send', 'x' => 'send'], ApiTokenRules::SCOPES_NOT_ARRAY],
            'non-list' => [[1 => 'send'], ApiTokenRules::SCOPES_NOT_ARRAY],
            'empty' => [[], ApiTokenRules::SCOPES_EMPTY],
            'integer' => [[1], ApiTokenRules::SCOPES_UNKNOWN],
            'null element' => [[null], ApiTokenRules::SCOPES_UNKNOWN],
            'nested' => [[['send']], ApiTokenRules::SCOPES_UNKNOWN],
            'unknown' => [['admin'], ApiTokenRules::SCOPES_UNKNOWN],
            'case' => [['Send'], ApiTokenRules::SCOPES_UNKNOWN],
            'padded' => [[' send '], ApiTokenRules::SCOPES_UNKNOWN],
        ];
    }

    public function testReportsNameAndScopesErrorsTogether(): void
    {
        $details = $this->detailsOf(self::body(['name' => '', 'scopes' => []]));

        $this->assertCount(2, $details);
        $this->assertSame(ApiTokenRules::SCOPES_EMPTY, $details[1]);
    }

    public function testReportsIntegrationIdsShapeErrorsAfterNameAndScopes(): void
    {
        $this->assertSame(
            ['name should not be empty', ApiTokenRules::SCOPES_EMPTY, ApiTokenRules::INTEGRATION_IDS_NOT_INTEGER],
            $this->detailsOf(['name' => '', 'scopes' => [], 'integrationIds' => ['1']]),
        );
    }

    public function testAnEmptyIntegrationListIsOnlyReportedOnceTheRestOfTheShapeIsValid(): void
    {
        $this->assertSame(
            ['name should not be empty'],
            $this->detailsOf(self::body(['name' => '', 'integrationIds' => []])),
        );
    }

    /**
     * A valid create body with the given values replaced.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function body(array $overrides = []): array
    {
        return array_replace(['name' => 'a', 'scopes' => ['send'], 'integrationIds' => [1]], $overrides);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private function detailsOf(array $body): array
    {
        try {
            ApiTokenRules::forCreate($body);
        } catch (ValidationFailedException $exception) {
            return $exception->details() ?? [];
        }

        $this->fail('Expected a ValidationFailedException.');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function messageOf(array $body): string
    {
        $name = $body['name'] ?? null;

        return match (true) {
            !array_key_exists('name', $body), $name === null, trim((string) (is_string($name) ? $name : 'x')) === ''
                => 'name should not be empty',
            !is_string($name) => 'name must be a string',
            default => 'name must be shorter than or equal to 255 characters',
        };
    }
}
