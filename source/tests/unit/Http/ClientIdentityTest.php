<?php

declare(strict_types=1);

namespace Pidgey\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pidgey\Http\ClientIdentity;

#[CoversClass(ClientIdentity::class)]
final class ClientIdentityTest extends TestCase
{
    #[DataProvider('headers')]
    public function testReadsTheClientAndItsVersion(?string $header, string $client, string $version): void
    {
        $identity = ClientIdentity::fromHeader($header);

        $this->assertSame($client, $identity->client);
        $this->assertSame($version, $identity->clientVersion);
    }

    /**
     * @return array<string, array{?string, string, string}>
     */
    public static function headers(): array
    {
        $longest = '1.2.3-' . str_repeat('a', 26);

        return [
            'cli' => ['pidgey-cli/1.2.3', 'cli', '1.2.3'],
            'node' => ['pidgey-client-node/0.3.0', 'node', '0.3.0'],
            'python' => ['pidgey-client-python/0.2.1', 'python', '0.2.1'],
            'other' => ['curl/8.0.1', 'other', 'unknown'],
            'plain node' => ['node', 'other', 'unknown'],
            'both CLI products' => ['pidgey-cli/2.0.0 pidgey-client-node/0.3.0', 'cli', '2.0.0'],
            'CLI after the library' => ['pidgey-client-node/0.3.0 pidgey-cli/2.0.0', 'cli', '2.0.0'],
            'node over python' => ['pidgey-client-python/1.0.0 pidgey-client-node/0.3.0', 'node', '0.3.0'],
            'application first' => ['my-app/9.9.9 pidgey-client-node/0.3.0', 'node', '0.3.0'],
            'missing' => [null, 'other', 'unknown'],
            'empty' => ['', 'other', 'unknown'],
            'bare name' => ['pidgey-cli', 'cli', 'unknown'],
            'empty version' => ['pidgey-cli/', 'cli', 'unknown'],
            'case differs' => ['Pidgey-CLI/1.0.0', 'other', 'unknown'],
            'repeated spaces' => ['  app/1   pidgey-client-node/0.3.0  ', 'node', '0.3.0'],
            'tab is not a separator' => ["app/1\tpidgey-client-node/0.3.0", 'other', 'unknown'],
            'repeated name' => ['pidgey-cli/1.0.0 pidgey-cli/2.0.0', 'cli', '1.0.0'],
            'two numbers' => ['pidgey-cli/1.2', 'cli', 'unknown'],
            'not a number' => ['pidgey-cli/v1.2.3', 'cli', 'unknown'],
            'invalid character' => ['pidgey-cli/1.2.3_1', 'cli', 'unknown'],
            'second slash' => ['pidgey-cli/1.2.3/4', 'cli', 'unknown'],
            'suffixes' => ['pidgey-cli/1.2.3-rc.1+build5', 'cli', '1.2.3-rc.1+build5'],
            '32 characters' => ["pidgey-cli/{$longest}", 'cli', $longest],
            '33 characters' => ["pidgey-cli/{$longest}a", 'cli', 'unknown'],
            'trailing newline' => ["pidgey-cli/1.2.3\n", 'cli', 'unknown'],
            'past character 200' => [str_repeat('a', 250) . ' pidgey-cli/1.0.0', 'cli', '1.0.0'],
        ];
    }

    public function testKeepsAMissingHeaderNullAndAnEmptyOneEmpty(): void
    {
        $this->assertNull(ClientIdentity::fromHeader(null)->userAgent);
        $this->assertSame('', ClientIdentity::fromHeader('')->userAgent);
    }

    public function testReplacesEveryByteOutsidePrintableAscii(): void
    {
        $identity = ClientIdentity::fromHeader("a\r\n\x00\x7F b\xC3\xA9 ~");

        $this->assertSame('a???? b?? ~', $identity->userAgent);
    }

    public function testCutsTheUserAgentTo200Characters(): void
    {
        $identity = ClientIdentity::fromHeader(str_repeat('a', 199) . 'bc');

        $this->assertSame(str_repeat('a', 199) . 'b', $identity->userAgent);
    }
}
