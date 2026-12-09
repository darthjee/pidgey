<?php

declare(strict_types=1);

namespace Pidgey\Tests\Unit\Model;

use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Pidgey\Model\Integration;
use Pidgey\Model\Row;

#[CoversClass(Integration::class)]
#[UsesClass(Row::class)]
final class IntegrationTest extends TestCase
{
    public function testFromRowMapsEveryColumn(): void
    {
        $integration = Integration::fromRow($this->row());

        $this->assertSame(7, $integration->id);
        $this->assertSame(3, $integration->organizationId);
        $this->assertSame('default', $integration->slug);
        $this->assertSame('Default', $integration->name);
        $this->assertTrue($integration->enabled);
        $this->assertSame('2026-01-02 03:04:05', $integration->createdAt->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $integration->createdAt->getTimezone()->getName());
        $this->assertSame('2026-02-03 04:05:06', $integration->updatedAt->format('Y-m-d H:i:s'));
    }

    public function testFromRowRejectsAMissingColumn(): void
    {
        $row = $this->row();
        unset($row['slug']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Integration::class . ": missing column 'slug'");

        Integration::fromRow($row);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        return [
            'id' => 7,
            'organization_id' => 3,
            'slug' => 'default',
            'name' => 'Default',
            'enabled' => 1,
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ];
    }
}
