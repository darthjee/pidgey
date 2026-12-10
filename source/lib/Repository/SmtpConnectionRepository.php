<?php

declare(strict_types=1);

namespace Pidgey\Repository;

use LogicException;
use PDO;
use PDOException;
use Pidgey\Model\SmtpConnection;
use Pidgey\Model\SmtpEncryption;
use SensitiveParameter;

/**
 * Reads and writes the `smtp_connections` table.
 *
 * A connection belongs to the organization of its integration: every organization-scoped query
 * joins `integrations` and filters on its `organization_id`. The `organization_id` column of
 * `smtp_connections` is neither read nor written.
 *
 * Wherever a transaction locks a connection, it locks the integration row first (shared, or
 * exclusive by the caller), so that writers of one integration cannot deadlock.
 *
 * Stores the SMTP password as ciphertext only, as opaque bytes: encrypting it happens in the
 * service, before the call. Bound values are never put in an exception message.
 */
final class SmtpConnectionRepository
{
    private const COLUMNS = 'c.id, i.organization_id, c.integration_id, c.name, c.host, c.port, '
        . 'c.encryption, c.username, c.password, c.from_address, c.active, c.created_at, c.updated_at';

    private const JOIN = 'JOIN integrations i ON i.id = c.integration_id';

    private const SELECT = 'SELECT ' . self::COLUMNS . ' FROM smtp_connections c ' . self::JOIN;

    private const IN_ORGANIZATION = ' WHERE i.organization_id = :organization_id AND c.id = :id';

    /**
     * Creates the repository on the request's connection.
     *
     * @param PDO $pdo Connection to the application database.
     */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Inserts an SMTP connection and returns it, re-read so column defaults (`active = false`,
     * `created_at`, `updated_at`) are reflected: a new connection always starts inactive.
     *
     * `$encryptedPassword` is the ciphertext produced by the service, stored as opaque bytes.
     * The rule that `username` and password are both set or both empty, and deciding which
     * connection is active, are the callers' jobs, as is passing an integration of the given
     * organization.
     *
     * @param integer        $organizationId    Organization of the integration.
     * @param integer        $integrationId     Integration of that organization holding it.
     * @param string         $name              Label shown in the UI.
     * @param string         $host              SMTP server hostname.
     * @param integer        $port              SMTP port.
     * @param SmtpEncryption $encryption        Transport encryption.
     * @param string|null    $username          SMTP auth username.
     * @param string|null    $encryptedPassword Ciphertext bytes of the SMTP auth password.
     * @param string         $fromAddress       Envelope sender and `From:` header.
     *
     * @return SmtpConnection
     *
     * @throws PDOException   When the statement fails (e.g. an unknown integration).
     * @throws LogicException When the inserted row cannot be read back.
     */
    public function create(
        int $organizationId,
        int $integrationId,
        string $name,
        string $host,
        int $port,
        SmtpEncryption $encryption,
        ?string $username,
        ?string $encryptedPassword,
        string $fromAddress,
    ): SmtpConnection {
        $statement = $this->pdo->prepare(
            'INSERT INTO smtp_connections '
            . '(integration_id, name, host, port, encryption, username, password, from_address) '
            . 'VALUES (:integration_id, :name, :host, :port, :encryption, :username, :password, :from_address)',
        );
        $statement->bindValue('integration_id', $integrationId, PDO::PARAM_INT);
        $statement->bindValue('name', $name, PDO::PARAM_STR);
        $statement->bindValue('host', $host, PDO::PARAM_STR);
        $statement->bindValue('port', $port, PDO::PARAM_INT);
        $statement->bindValue('encryption', $encryption->value, PDO::PARAM_STR);
        $statement->bindValue('username', $username, $username === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(
            'password',
            $encryptedPassword,
            $encryptedPassword === null ? PDO::PARAM_NULL : PDO::PARAM_LOB,
        );
        $statement->bindValue('from_address', $fromAddress, PDO::PARAM_STR);
        $statement->execute();
        $id = (int) $this->pdo->lastInsertId();

        return $this->findInOrganization($organizationId, $id)
            ?? throw new LogicException("SMTP connection {$id} was inserted but cannot be read back.");
    }

    /**
     * Finds an SMTP connection by id within one organization.
     *
     * @param integer $organizationId Organization the connection must belong to.
     * @param integer $id             Primary key.
     *
     * @return SmtpConnection|null Null when no connection of this organization has this id.
     *
     * @throws PDOException When the statement fails.
     */
    public function findInOrganization(int $organizationId, int $id): ?SmtpConnection
    {
        return $this->fetchOne(
            self::SELECT . self::IN_ORGANIZATION,
            ['organization_id' => $organizationId, 'id' => $id],
        );
    }

    /**
     * Finds the SMTP connection a send authenticated by one API token uses.
     *
     * A candidate is the active connection of an enabled integration that is linked to the token
     * and belongs to the organization of the token (as read from the token row). Among the
     * candidates, the one of the integration with the lowest id wins. The organization filter is
     * applied even though links are only created within one organization, so that a corrupt link
     * can never reach another organization's connection.
     *
     * `$integrationSlug` narrows the candidates to that integration. Today's callers pass none:
     * the request selector that would is not built yet.
     *
     * @param integer     $apiTokenId      API token whose links are followed.
     * @param integer     $organizationId  Organization of that token.
     * @param string|null $integrationSlug Slug of the only integration to consider, or null.
     *
     * @return SmtpConnection|null Null when the token has no candidate.
     *
     * @throws PDOException When the statement fails.
     */
    public function findSendableForToken(
        int $apiTokenId,
        int $organizationId,
        ?string $integrationSlug = null,
    ): ?SmtpConnection {
        $params = ['api_token_id' => $apiTokenId, 'organization_id' => $organizationId];
        $slugCondition = '';

        if ($integrationSlug !== null) {
            $params['slug'] = $integrationSlug;
            $slugCondition = ' AND i.slug = :slug';
        }

        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM api_token_integrations l '
            . 'JOIN integrations i ON i.id = l.integration_id '
            . 'JOIN smtp_connections c ON c.active_integration_id = i.id '
            . 'WHERE l.api_token_id = :api_token_id AND i.organization_id = :organization_id '
            . 'AND i.enabled = TRUE' . $slugCondition
            . ' ORDER BY i.id LIMIT 1',
            $params,
        );
    }

    /**
     * Lists the SMTP connections of one integration of an organization, in ascending id order.
     *
     * @param integer $organizationId Organization the integration must belong to.
     * @param integer $integrationId  Integration holding the connections.
     *
     * @return list<SmtpConnection> Empty when it has none, or is not of this organization.
     *
     * @throws PDOException When the statement fails.
     */
    public function listByIntegration(int $organizationId, int $integrationId): array
    {
        $statement = $this->pdo->prepare(
            self::SELECT . ' WHERE i.organization_id = :organization_id AND c.integration_id = :integration_id'
            . ' ORDER BY c.id',
        );
        $statement->execute(['organization_id' => $organizationId, 'integration_id' => $integrationId]);

        return array_map(
            static fn (array $row): SmtpConnection => SmtpConnection::fromRow($row),
            $statement->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    /**
     * Lists every connection that stores a password, across all organizations, in ascending id
     * order; used only by the key rotation command (`bin/reencrypt-smtp-passwords`).
     *
     * @return list<array{id: integer, organizationId: integer}> Ids only, never the stored bytes.
     *
     * @throws PDOException When the statement fails.
     */
    public function listIdsWithPassword(): array
    {
        $statement = $this->pdo->query(
            'SELECT c.id, i.organization_id FROM smtp_connections c ' . self::JOIN
            . ' WHERE c.password IS NOT NULL ORDER BY c.id',
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'organizationId' => (int) $row['organization_id'],
            ],
            $statement->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    /**
     * Reads the stored password bytes of one connection, without locking.
     *
     * @param integer $organizationId Organization the connection must belong to.
     * @param integer $id             Primary key.
     *
     * @return string|null The stored bytes; null when the row is gone or stores no password.
     *
     * @throws PDOException When the statement fails.
     */
    public function findEncryptedPassword(int $organizationId, int $id): ?string
    {
        return $this->fetchPassword(
            'SELECT c.password FROM smtp_connections c ' . self::JOIN . self::IN_ORGANIZATION,
            $organizationId,
            $id,
        );
    }

    /**
     * Locks one connection (`SELECT … FOR UPDATE`) and reads its stored password bytes; must run
     * inside a transaction, which holds the lock until it ends. The integration row is locked
     * shared first.
     *
     * @param integer $organizationId Organization the connection must belong to.
     * @param integer $id             Primary key.
     *
     * @return string|null The stored bytes; null when the row is gone or stores no password.
     *
     * @throws PDOException When the statement fails.
     */
    public function lockEncryptedPassword(int $organizationId, int $id): ?string
    {
        $this->lockIntegrationOf($organizationId, $id);

        return $this->fetchPassword(
            'SELECT c.password FROM smtp_connections c ' . self::JOIN . self::IN_ORGANIZATION . ' FOR UPDATE OF c',
            $organizationId,
            $id,
        );
    }

    /**
     * Replaces the stored password bytes of one connection, keeping `updated_at` unchanged (a
     * re-encryption is not an edit).
     *
     * @param integer $organizationId    Organization the connection must belong to.
     * @param integer $id                Primary key.
     * @param string  $encryptedPassword Ciphertext bytes of the SMTP auth password.
     *
     * @return void
     *
     * @throws PDOException When the statement fails.
     */
    public function replaceEncryptedPassword(
        int $organizationId,
        int $id,
        #[SensitiveParameter] string $encryptedPassword,
    ): void {
        $statement = $this->pdo->prepare(
            'UPDATE smtp_connections c ' . self::JOIN . ' SET c.password = :password, c.updated_at = c.updated_at'
            . self::IN_ORGANIZATION,
        );
        $statement->bindValue('password', $encryptedPassword, PDO::PARAM_LOB);
        $statement->bindValue('organization_id', $organizationId, PDO::PARAM_INT);
        $statement->bindValue('id', $id, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * Locks one connection of an organization (`SELECT … FOR UPDATE`) and reads it; must run
     * inside a transaction, which holds the row lock until it ends. Its integration row is
     * locked shared first (a no-op for a caller already holding it exclusively).
     *
     * @param integer $organizationId Organization the connection must belong to.
     * @param integer $id             Primary key.
     *
     * @return SmtpConnection|null Null when no connection of this organization has this id.
     *
     * @throws PDOException When the statement fails.
     */
    public function lockInOrganization(int $organizationId, int $id): ?SmtpConnection
    {
        $this->lockIntegrationOf($organizationId, $id);

        return $this->fetchOne(
            self::SELECT . self::IN_ORGANIZATION . ' FOR UPDATE OF c',
            ['organization_id' => $organizationId, 'id' => $id],
        );
    }

    /**
     * Writes the editable settings of one connection: name, host, port, encryption, username,
     * from address and, only when `$passwordChanged`, the password. Never writes `active`, so an
     * update cannot overwrite a concurrent activation or deactivation.
     *
     * Validation (credential pairing, encryption) is the caller's job; the caller should hold
     * the row lock of lockInOrganization() in the same transaction.
     *
     * @param SmtpConnection $merged            Stored row merged with the request; its id and
     *                                          organization id select the row. Its
     *                                          `encryptedPassword` is ignored.
     * @param boolean        $passwordChanged   Whether the password column is written.
     * @param string|null    $encryptedPassword New ciphertext bytes, or null to clear the
     *                                          password; ignored when `$passwordChanged` is
     *                                          false.
     *
     * @return void
     *
     * @throws PDOException When the statement fails.
     */
    public function update(
        SmtpConnection $merged,
        bool $passwordChanged,
        #[SensitiveParameter] ?string $encryptedPassword,
    ): void {
        $password = $passwordChanged ? ', c.password = :password' : '';
        $statement = $this->pdo->prepare(
            'UPDATE smtp_connections c ' . self::JOIN . ' SET c.name = :name, c.host = :host, c.port = :port, '
            . 'c.encryption = :encryption, c.username = :username, c.from_address = :from_address' . $password
            . self::IN_ORGANIZATION,
        );
        $statement->bindValue('name', $merged->name, PDO::PARAM_STR);
        $statement->bindValue('host', $merged->host, PDO::PARAM_STR);
        $statement->bindValue('port', $merged->port, PDO::PARAM_INT);
        $statement->bindValue('encryption', $merged->encryption->value, PDO::PARAM_STR);
        $statement->bindValue(
            'username',
            $merged->username,
            $merged->username === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
        );
        $statement->bindValue('from_address', $merged->fromAddress, PDO::PARAM_STR);

        if ($passwordChanged) {
            $statement->bindValue(
                'password',
                $encryptedPassword,
                $encryptedPassword === null ? PDO::PARAM_NULL : PDO::PARAM_LOB,
            );
        }

        $statement->bindValue('organization_id', $merged->organizationId, PDO::PARAM_INT);
        $statement->bindValue('id', $merged->id, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * Deletes one connection of an organization (hard delete), active or not.
     *
     * @param integer $organizationId Organization the connection must belong to.
     * @param integer $id             Primary key.
     *
     * @return boolean False when no connection of this organization has this id.
     *
     * @throws PDOException When the statement fails.
     */
    public function delete(int $organizationId, int $id): bool
    {
        $statement = $this->pdo->prepare(
            'DELETE c FROM smtp_connections c ' . self::JOIN . self::IN_ORGANIZATION,
        );
        $statement->execute(['organization_id' => $organizationId, 'id' => $id]);

        return $statement->rowCount() > 0;
    }

    /**
     * Deletes every connection of one integration, active or not.
     *
     * Must run inside a transaction that already holds the row lock of an integration of the
     * caller's organization (IntegrationRepository::lockForUpdate()); this is documented, not
     * checked.
     *
     * @param integer $integrationId Integration holding the connections.
     *
     * @return void
     *
     * @throws PDOException When the statement fails.
     */
    public function deleteByIntegration(int $integrationId): void
    {
        $this->pdo->prepare('DELETE FROM smtp_connections WHERE integration_id = :integration_id')
            ->execute(['integration_id' => $integrationId]);
    }

    /**
     * Makes one connection the only active connection of its integration: first deactivates every
     * other connection of the integration, then activates the target, so the unique index on
     * `active_integration_id` is never hit. Connections of other integrations are not touched.
     *
     * Must run inside a transaction that already holds the integration row lock
     * (IntegrationRepository::lockForUpdate()); this is documented, not checked.
     *
     * @param integer $integrationId Integration of the caller's organization holding it.
     * @param integer $id            Primary key of the connection to activate.
     *
     * @return void
     *
     * @throws PDOException When a statement fails.
     */
    public function activate(int $integrationId, int $id): void
    {
        $params = ['integration_id' => $integrationId, 'id' => $id];
        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = FALSE '
            . 'WHERE integration_id = :integration_id AND id <> :id AND active = TRUE',
        )->execute($params);
        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = TRUE WHERE integration_id = :integration_id AND id = :id',
        )->execute($params);
    }

    /**
     * Makes one connection inactive; other connections are never changed.
     *
     * Must run inside a transaction that already holds the integration row lock
     * (IntegrationRepository::lockForUpdate()); this is documented, not checked.
     *
     * @param integer $integrationId Integration of the caller's organization holding it.
     * @param integer $id            Primary key of the connection to deactivate.
     *
     * @return void
     *
     * @throws PDOException When the statement fails.
     */
    public function deactivate(int $integrationId, int $id): void
    {
        $this->pdo->prepare(
            'UPDATE smtp_connections SET active = FALSE WHERE integration_id = :integration_id AND id = :id',
        )->execute(['integration_id' => $integrationId, 'id' => $id]);
    }

    /**
     * Locks, shared, the integration row of one connection of an organization, if there is one.
     * The connection row is read without a lock.
     *
     * @param integer $organizationId Organization the connection must belong to.
     * @param integer $id             Primary key of the connection.
     *
     * @return void
     *
     * @throws PDOException When the statement fails.
     */
    private function lockIntegrationOf(int $organizationId, int $id): void
    {
        $statement = $this->pdo->prepare(
            'SELECT i.id, i.name FROM smtp_connections c ' . self::JOIN . self::IN_ORGANIZATION . ' FOR SHARE OF i',
        );
        $statement->execute(['organization_id' => $organizationId, 'id' => $id]);
        $statement->closeCursor();
    }

    /**
     * Runs a single-row `password` query.
     *
     * @param string  $sql            Statement with `:organization_id` and `:id` placeholders.
     * @param integer $organizationId Organization the connection must belong to.
     * @param integer $id             Primary key.
     *
     * @return string|null
     *
     * @throws PDOException When the statement fails.
     */
    private function fetchPassword(string $sql, int $organizationId, int $id): ?string
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute(['organization_id' => $organizationId, 'id' => $id]);
        $password = $statement->fetchColumn();

        return is_string($password) ? $password : null;
    }

    /**
     * Runs a single-row query and builds the SMTP connection, if any.
     *
     * @param string               $sql    Statement with named placeholders.
     * @param array<string, mixed> $params Placeholder name => value.
     *
     * @return SmtpConnection|null
     *
     * @throws PDOException When the statement fails.
     */
    private function fetchOne(string $sql, array $params): ?SmtpConnection
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : SmtpConnection::fromRow($row);
    }
}
