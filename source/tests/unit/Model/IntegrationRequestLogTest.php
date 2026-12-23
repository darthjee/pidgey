<?php

declare(strict_types=1);

namespace Pidgey\Tests\Unit\Model;

use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Pidgey\Model\IntegrationRequestLog;
use Pidgey\Model\IntegrationRequestLogStatus;
use Pidgey\Model\Row;
use UnexpectedValueException;

#[CoversClass(IntegrationRequestLog::class)]
#[UsesClass(Row::class)]
final class IntegrationRequestLogTest extends TestCase
{
    public function testFromRowMapsEveryColumn(): void
    {
        $log = IntegrationRequestLog::fromRow($this->row());

        $this->assertSame(41, $log->id);
        $this->assertSame(7, $log->organizationId);
        $this->assertSame(3, $log->integrationId);
        $this->assertSame(9, $log->apiTokenId);
        $this->assertSame('alice@example.com', $log->recipient);
        $this->assertSame(IntegrationRequestLogStatus::Sent, $log->status);
        $this->assertSame('2026-01-02 03:04:05', $log->createdAt->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $log->createdAt->getTimezone()->getName());
    }

    public function testFromRowMapsIntegrationIdToNullWhenNull(): void
    {
        $log = IntegrationRequestLog::fromRow(['integration_id' => null] + $this->row());

        $this->assertNull($log->integrationId);
    }

    public function testFromRowConvertsAFailedStatus(): void
    {
        $log = IntegrationRequestLog::fromRow(['status' => 'failed'] + $this->row());

        $this->assertSame(IntegrationRequestLogStatus::Failed, $log->status);
    }

    public function testFromRowRejectsAnUnknownStatus(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage("column 'status'");

        IntegrationRequestLog::fromRow(['status' => 'pending'] + $this->row());
    }

    public function testFromRowRejectsAMissingColumn(): void
    {
        $row = $this->row();
        unset($row['recipient']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(IntegrationRequestLog::class . ": missing column 'recipient'");

        IntegrationRequestLog::fromRow($row);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        return [
            'id' => 41,
            'organization_id' => 7,
            'integration_id' => 3,
            'api_token_id' => 9,
            'recipient' => 'alice@example.com',
            'status' => 'sent',
            'created_at' => '2026-01-02 03:04:05',
        ];
    }
}
