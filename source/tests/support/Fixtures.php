<?php

declare(strict_types=1);

namespace Pidgey\Tests\Support;

use PDO;

/**
 * Creates rows for integration tests with plain SQL (never through the repository under test).
 *
 * Each table's implementation adds one method (`organization()`, `user()`, …) taking named
 * overrides, filling the rest with valid defaults (unique values for unique columns) and
 * returning the new id. A fixture creates the rows it depends on.
 */
final class Fixtures
{
    /** A fixed `password_hash()`-shaped digest; fixtures never hash at run time. */
    public const PASSWORD_DIGEST = '$2y$10$abcdefghijklmnopqrstuuJ6C3D5yWv0cZx1vQ8kYb2e4f6g8h0i2';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * A value unique to this run, e.g. `user-3f9a1c0b2d4e`, for unique columns.
     */
    public function unique(string $prefix): string
    {
        return $prefix . '-' . bin2hex(random_bytes(6));
    }

    /**
     * Inserts one row and returns its `AUTO_INCREMENT` id.
     *
     * `$table` and the keys of `$values` are identifiers and must be literals from the fixture
     * source; the values are bound as named parameters.
     *
     * @param array<string, mixed> $values Column name => value.
     */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $statement = $this->pdo->prepare(
            "INSERT INTO `{$table}` (`" . implode('`, `', $columns) . '`) '
            . 'VALUES (:' . implode(', :', $columns) . ')',
        );
        $statement->execute($values);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Inserts an organization and returns its id.
     */
    public function organization(?string $name = null): int
    {
        return $this->insert('organizations', ['name' => $name ?? $this->unique('organization')]);
    }

    /**
     * Inserts a user and returns its id, creating an organization when none is given.
     *
     * Defaults: unique username and email, an approved, non-admin user.
     */
    public function user(
        ?int $organizationId = null,
        ?string $username = null,
        ?string $email = null,
        string $passwordDigest = self::PASSWORD_DIGEST,
        bool $isAdmin = false,
        string $status = 'approved',
    ): int {
        return $this->insert('users', [
            'organization_id' => $organizationId ?? $this->organization(),
            'username' => $username ?? $this->unique('user'),
            'email' => $email ?? $this->unique('user') . '@example.com',
            'password_digest' => $passwordDigest,
            'is_admin' => (int) $isAdmin,
            'status' => $status,
        ]);
    }

    /**
     * Inserts a refresh token and returns its id, creating a user when none is given.
     *
     * Defaults: a random digest and session uuid, issued now, expiring in 30 days, not
     * revoked, with the session started when the token was issued. Dates are UTC
     * `Y-m-d H:i:s` strings.
     */
    public function refreshToken(
        ?int $userId = null,
        ?string $tokenHash = null,
        ?string $sessionUuid = null,
        ?string $issuedAt = null,
        ?string $expiresAt = null,
        ?string $revokedAt = null,
        ?string $revokedReason = null,
        ?string $startedAt = null,
    ): int {
        $issuedAt ??= $this->at('now');

        return $this->insert('refresh_tokens', [
            'token_hash' => $tokenHash ?? $this->digest(),
            'user_id' => $userId ?? $this->user(),
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt ?? $this->at('+30 days'),
            'revoked_at' => $revokedAt,
            'revoked_reason' => $revokedReason,
            'session_uuid' => $sessionUuid ?? $this->uuid(),
            'started_at' => $startedAt ?? $issuedAt,
        ]);
    }

    /**
     * Inserts a password reset token and returns its id, creating a user when none is given.
     *
     * Defaults: a random digest, created now, expiring in one hour, unused.
     */
    public function passwordResetToken(
        ?int $userId = null,
        ?string $tokenHash = null,
        ?string $createdAt = null,
        ?string $expiresAt = null,
        ?string $usedAt = null,
    ): int {
        return $this->insert('password_reset_tokens', [
            'token_hash' => $tokenHash ?? $this->digest(),
            'user_id' => $userId ?? $this->user(),
            'created_at' => $createdAt ?? $this->at('now'),
            'expires_at' => $expiresAt ?? $this->at('+1 hour'),
            'used_at' => $usedAt,
        ]);
    }

    /**
     * Inserts a device authorization request and returns its id.
     *
     * `$userId` false (the default) creates a user; null stores a null `user_id` (a username
     * that does not exist). Defaults: a unique username, random uuid and poll token digest,
     * created now, expiring in 10 minutes, no approver and no attempts.
     */
    public function authorizationRequest(
        int|false|null $userId = false,
        ?string $uuid = null,
        ?string $pollTokenHash = null,
        string $status = 'open',
        ?string $username = null,
        ?int $approvedByUserId = null,
        ?string $createdAt = null,
        ?string $expiresAt = null,
    ): int {
        return $this->insert('authorization_requests', [
            'uuid' => $uuid ?? $this->uuid(),
            'username' => $username ?? $this->unique('user'),
            'user_id' => $userId === false ? $this->user() : $userId,
            'status' => $status,
            'poll_token_hash' => $pollTokenHash ?? $this->digest(),
            'request_ip' => '203.0.113.7',
            'request_user_agent' => 'PHPUnit',
            'approved_by_user_id' => $approvedByUserId,
            'created_at' => $createdAt ?? $this->at('now'),
            'expires_at' => $expiresAt ?? $this->at('+10 minutes'),
        ]);
    }

    /**
     * Inserts a user's account edit lockout row and returns its id, creating a user when none
     * is given.
     */
    public function accountEditLockout(
        ?int $userId = null,
        int $failedAttempts = 0,
        ?string $lockedUntil = null,
    ): int {
        return $this->insert('account_edit_lockouts', [
            'user_id' => $userId ?? $this->user(),
            'failed_attempts' => $failedAttempts,
            'locked_until' => $lockedUntil,
        ]);
    }

    /**
     * Inserts an organization API token and returns its id, creating an organization when none
     * is given.
     *
     * Defaults: a unique name, the `pdg_` prefix, a random digest, scopes `["send"]`, never
     * used and not revoked. Dates are UTC `Y-m-d H:i:s` strings.
     *
     * @param list<string> $scopes Scope names, stored as a JSON list.
     */
    public function apiToken(
        ?int $organizationId = null,
        ?string $name = null,
        string $tokenPrefix = 'pdg_',
        ?string $tokenHash = null,
        array $scopes = ['send'],
        ?string $lastUsedAt = null,
        ?string $revokedAt = null,
    ): int {
        return $this->insert('api_tokens', [
            'organization_id' => $organizationId ?? $this->organization(),
            'name' => $name ?? $this->unique('token'),
            'token_prefix' => $tokenPrefix,
            'token_hash' => $tokenHash ?? $this->digest(),
            'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR),
            'last_used_at' => $lastUsedAt,
            'revoked_at' => $revokedAt,
        ]);
    }

    /**
     * Inserts an organization integration and returns its id, creating an organization when none
     * is given.
     *
     * Defaults: a unique slug and name, enabled.
     */
    public function integration(
        ?int $organizationId = null,
        ?string $slug = null,
        ?string $name = null,
        bool $enabled = true,
    ): int {
        return $this->insert('integrations', [
            'organization_id' => $organizationId ?? $this->organization(),
            'slug' => $slug ?? $this->unique('integration'),
            'name' => $name ?? $this->unique('Integration'),
            'enabled' => (int) $enabled,
        ]);
    }

    /**
     * Inserts an SMTP connection and returns its id.
     *
     * Defaults: a unique name, Mailpit (`mailpit:1025`) without encryption, no credentials, an
     * inactive connection. `$password` is stored as raw bytes (the ciphertext a service would
     * produce).
     *
     * `$integrationId` false (the default) holds it in the organization's `default` integration,
     * created when missing (as is the organization when none is given). An id holds it in that
     * integration, whose organization is then the connection's. Both leave the
     * `organization_id` column null, as the application does. Null stores the legacy row of a
     * release older than integrations: `organization_id` set and no integration.
     */
    public function smtpConnection(
        ?int $organizationId = null,
        ?string $name = null,
        string $host = 'mailpit',
        int $port = 1025,
        string $encryption = 'none',
        ?string $username = null,
        ?string $password = null,
        string $fromAddress = 'noreply@example.com',
        bool $active = false,
        int|false|null $integrationId = false,
    ): int {
        $legacyOrganizationId = null;

        if ($integrationId === null) {
            $legacyOrganizationId = $organizationId ?? $this->organization();
        }

        if ($integrationId === false) {
            $integrationId = $this->defaultIntegration($organizationId ?? $this->organization());
        }

        return $this->insert('smtp_connections', [
            'organization_id' => $legacyOrganizationId,
            'name' => $name ?? $this->unique('smtp'),
            'host' => $host,
            'port' => $port,
            'encryption' => $encryption,
            'username' => $username,
            'password' => $password,
            'from_address' => $fromAddress,
            'active' => (int) $active,
            'integration_id' => $integrationId,
        ]);
    }

    /**
     * Returns the id of the organization's `default` integration, inserting it when missing.
     */
    public function defaultIntegration(int $organizationId): int
    {
        $statement = $this->pdo->prepare(
            "SELECT id FROM integrations WHERE organization_id = :organization_id AND slug = 'default'",
        );
        $statement->execute(['organization_id' => $organizationId]);
        $id = $statement->fetchColumn();

        return $id === false ? $this->integration($organizationId, 'default', 'Default') : (int) $id;
    }

    /**
     * Links an API token to an integration. Both rows must exist; nothing checks that they share
     * an organization, so a test can build a corrupt link.
     */
    public function apiTokenIntegration(int $apiTokenId, int $integrationId): void
    {
        $this->insert('api_token_integrations', [
            'api_token_id' => $apiTokenId,
            'integration_id' => $integrationId,
        ]);
    }

    /**
     * A random SHA-256-shaped hex digest (64 characters), never derived from a plain token.
     */
    private function digest(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * A random version 4 UUID string.
     */
    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * A `DATETIME` value in UTC for a `strtotime()` expression relative to now (e.g. `+1 hour`).
     */
    private function at(string $relative): string
    {
        return gmdate('Y-m-d H:i:s', (int) strtotime($relative));
    }
}
