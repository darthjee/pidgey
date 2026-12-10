<?php

declare(strict_types=1);

namespace Pidgey\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Pidgey\Http\HttpException;
use Pidgey\Http\UnknownIntegrationException;

#[CoversClass(UnknownIntegrationException::class)]
#[UsesClass(HttpException::class)]
final class UnknownIntegrationExceptionTest extends TestCase
{
    public function testIsA422WithAFixedCodeAndMessage(): void
    {
        $error = new UnknownIntegrationException();

        $this->assertInstanceOf(HttpException::class, $error);
        $this->assertSame(422, $error->status());
        $this->assertSame('UNKNOWN_INTEGRATION', $error->errorCode());
        $this->assertSame('No integration with this slug is available to this API token', $error->errorMessage());
    }
}
