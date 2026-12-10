<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Schema;

use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Pidgey\Tests\Support\SchemaTestCase;

#[CoversNothing]
final class SchemaColumnsTest extends SchemaTestCase
{
    /**
     * @return array<string, array{string, array<string, array<string, mixed>>}>
     */
    public static function columnsProvider(): array
    {
        return [
            'organizations' => [
                'organizations',
                [
                    'id' => self::ID,
                    'name' => self::VARCHAR_255,
                    'created_at' => self::CREATED_AT,
                    'updated_at' => self::UPDATED_AT,
                ],
            ],
            'users' => [
                'users',
                [
                    'id' => self::ID,
                    'organization_id' => self::BIGINT,
                    'username' => self::VARCHAR_255,
                    'email' => self::VARCHAR_255,
                    'password_digest' => self::VARCHAR_255,
                    'is_admin' => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '0', 'extra' => ''],
                    'status' => [
                        'type' => "enum('pending','approved','denied')",
                        'nullable' => false,
                        'default' => null,
                        'extra' => '',
                    ],
                    'created_at' => self::CREATED_AT,
                    'updated_at' => self::UPDATED_AT,
                ],
            ],
            'refresh_tokens' => [
                'refresh_tokens',
                [
                    'id' => self::ID,
                    'token_hash' => self::CHAR_64,
                    'user_id' => self::BIGINT,
                    'issued_at' => self::CREATED_AT,
                    'expires_at' => self::DATETIME,
                    'revoked_at' => self::NULLABLE_DATETIME,
                    'revoked_reason' => ['type' => 'varchar(32)', 'nullable' => true, 'default' => null, 'extra' => ''],
                    'session_uuid' => ['type' => 'varchar(36)', 'nullable' => false, 'default' => null, 'extra' => ''],
                    'started_at' => self::DATETIME,
                ],
            ],
            'password_reset_tokens' => [
                'password_reset_tokens',
                [
                    'id' => self::ID,
                    'token_hash' => self::CHAR_64,
                    'user_id' => self::BIGINT,
                    'created_at' => self::CREATED_AT,
                    'expires_at' => self::DATETIME,
                    'used_at' => self::NULLABLE_DATETIME,
                ],
            ],
            'authorization_requests' => [
                'authorization_requests',
                [
                    'id' => self::ID,
                    'uuid' => ['type' => 'varchar(36)', 'nullable' => false, 'default' => null, 'extra' => ''],
                    'username' => self::VARCHAR_255,
                    'user_id' => self::NULLABLE_BIGINT,
                    'status' => [
                        'type' => "enum('open','approved','denied','logged','expired')",
                        'nullable' => false,
                        'default' => 'open',
                        'extra' => '',
                    ],
                    'poll_token_hash' => self::CHAR_64,
                    'request_ip' => ['type' => 'varchar(45)', 'nullable' => false, 'default' => null, 'extra' => ''],
                    'request_user_agent' => [
                        'type' => 'varchar(512)',
                        'nullable' => false,
                        'default' => null,
                        'extra' => '',
                    ],
                    'approved_by_user_id' => self::NULLABLE_BIGINT,
                    'created_at' => self::CREATED_AT,
                    'expires_at' => self::DATETIME,
                    'resolved_at' => self::NULLABLE_DATETIME,
                    'logged_at' => self::NULLABLE_DATETIME,
                    'authorize_failed_attempts' => self::COUNTER,
                    'authorize_locked_until' => self::NULLABLE_DATETIME,
                ],
            ],
            'account_edit_lockouts' => [
                'account_edit_lockouts',
                [
                    'id' => self::ID,
                    'user_id' => self::BIGINT,
                    'failed_attempts' => self::COUNTER,
                    'locked_until' => self::NULLABLE_DATETIME,
                    'created_at' => self::CREATED_AT,
                    'updated_at' => self::UPDATED_AT,
                ],
            ],
            'api_tokens' => [
                'api_tokens',
                [
                    'id' => self::ID,
                    'organization_id' => self::BIGINT,
                    'name' => self::VARCHAR_255,
                    'token_prefix' => ['type' => 'varchar(16)', 'nullable' => false, 'default' => null, 'extra' => ''],
                    'token_hash' => self::CHAR_64,
                    'scopes' => ['type' => 'json', 'nullable' => false, 'default' => null, 'extra' => ''],
                    'created_at' => self::CREATED_AT,
                    'last_used_at' => self::NULLABLE_DATETIME,
                    'revoked_at' => self::NULLABLE_DATETIME,
                ],
            ],
            'smtp_connections' => [
                'smtp_connections',
                [
                    'id' => self::ID,
                    'organization_id' => self::NULLABLE_BIGINT,
                    'name' => self::VARCHAR_255,
                    'host' => self::VARCHAR_255,
                    'port' => ['type' => 'int', 'nullable' => false, 'default' => null, 'extra' => ''],
                    'encryption' => [
                        'type' => "enum('none','tls','ssl')",
                        'nullable' => false,
                        'default' => null,
                        'extra' => '',
                    ],
                    'username' => ['type' => 'varchar(255)', 'nullable' => true, 'default' => null, 'extra' => ''],
                    'password' => ['type' => 'varbinary(2048)', 'nullable' => true, 'default' => null, 'extra' => ''],
                    'from_address' => self::VARCHAR_255,
                    'active' => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '0', 'extra' => ''],
                    'created_at' => self::CREATED_AT,
                    'updated_at' => self::UPDATED_AT,
                    'active_organization_id' => [
                        'type' => 'bigint',
                        'nullable' => true,
                        'default' => null,
                        'extra' => 'STORED GENERATED',
                    ],
                    'integration_id' => self::NULLABLE_BIGINT,
                    'active_integration_id' => [
                        'type' => 'bigint',
                        'nullable' => true,
                        'default' => null,
                        'extra' => 'STORED GENERATED',
                    ],
                ],
            ],
            'integrations' => [
                'integrations',
                [
                    'id' => self::ID,
                    'organization_id' => self::BIGINT,
                    'slug' => ['type' => 'varchar(64)', 'nullable' => false, 'default' => null, 'extra' => ''],
                    'name' => self::VARCHAR_255,
                    'enabled' => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '1', 'extra' => ''],
                    'created_at' => self::CREATED_AT,
                    'updated_at' => self::UPDATED_AT,
                ],
            ],
            'api_token_integrations' => [
                'api_token_integrations',
                [
                    'api_token_id' => self::BIGINT,
                    'integration_id' => self::BIGINT,
                ],
            ],
            'smtp_test_limits' => [
                'smtp_test_limits',
                [
                    'id' => self::ID,
                    'organization_id' => self::BIGINT,
                    'window_started_at' => self::DATETIME,
                    'attempts' => self::COUNTER,
                    'busy_until' => self::NULLABLE_DATETIME,
                    'created_at' => self::CREATED_AT,
                    'updated_at' => self::UPDATED_AT,
                ],
            ],
            'idempotency_keys' => [
                'idempotency_keys',
                [
                    'id' => self::ID,
                    'organization_id' => self::BIGINT,
                    'key_hash' => self::CHAR_64,
                    'request_hash' => self::CHAR_64,
                    'state' => [
                        'type' => "enum('in_flight','completed')",
                        'nullable' => false,
                        'default' => null,
                        'extra' => '',
                    ],
                    'response_status' => ['type' => 'smallint', 'nullable' => true, 'default' => null, 'extra' => ''],
                    'response_body' => ['type' => 'mediumtext', 'nullable' => true, 'default' => null, 'extra' => ''],
                    'lease_until' => self::DATETIME,
                    'expires_at' => self::DATETIME,
                    'created_at' => self::CREATED_AT,
                    'updated_at' => self::UPDATED_AT,
                ],
            ],
        ];
    }

    #[DataProvider('columnsProvider')]
    public function testColumns(string $table, array $expected): void
    {
        $this->assertSame($expected, $this->columns($table));
    }

    public function testUsersStatusHasNoDefault(): void
    {
        $columns = $this->columns('users');

        $this->assertNull($columns['status']['default']);
    }

    public function testApiTokenIntegrationsHasACompositePrimaryKey(): void
    {
        $statement = self::pdo()->query(
            'SELECT column_name FROM information_schema.statistics WHERE table_schema = DATABASE() '
            . "AND table_name = 'api_token_integrations' AND index_name = 'PRIMARY' ORDER BY seq_in_index",
        );

        $this->assertSame(['api_token_id', 'integration_id'], $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function activeColumnsProvider(): array
    {
        return [
            'per organization' => ['active_organization_id', 'organization_id'],
            'per integration' => ['active_integration_id', 'integration_id'],
        ];
    }

    #[DataProvider('activeColumnsProvider')]
    public function testSmtpConnectionsActiveColumnIsGeneratedFromActive(string $column, string $source): void
    {
        $statement = self::pdo()->prepare(
            'SELECT generation_expression FROM information_schema.columns '
            . 'WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column',
        );
        $statement->execute(['table' => 'smtp_connections', 'column' => $column]);
        $expression = strtolower((string) $statement->fetchColumn());

        $this->assertStringContainsString('if(', str_replace(' ', '', $expression));
        $this->assertStringContainsString('`active`', $expression);
        $this->assertStringContainsString("`{$source}`", $expression);
        $this->assertStringContainsString('null', $expression);
    }
}
