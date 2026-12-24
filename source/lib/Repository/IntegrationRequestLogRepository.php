<?php

declare(strict_types=1);

namespace Pidgey\Repository;

use LogicException;
use PDO;
use PDOException;
use Pidgey\Model\IntegrationRequestLog;
use Pidgey\Model\IntegrationRequestLogOverview;
use Pidgey\Model\IntegrationRequestLogStatus;

/**
 * Reads and writes the `integration_request_logs` table: one row per send attempted through
 * `POST /v1/messages`, written once its outcome is known and never updated.
 */
final class IntegrationRequestLogRepository
{
    private const COLUMNS = 'id, organization_id, integration_id, api_token_id, recipient, status, created_at';

    private const SEARCH_BASE = 'FROM integration_request_logs l'
        . ' LEFT JOIN integrations i ON i.id = l.integration_id'
        . ' WHERE l.organization_id = :organization_id';

    /**
     * Creates the repository on the request's connection.
     *
     * @param PDO $pdo Connection to the application database.
     */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Inserts the log row of a send attempt and re-reads it, so `created_at` (the
     * `CURRENT_TIMESTAMP` default) comes back populated.
     *
     * @param integer                     $organizationId Owning organization.
     * @param integer|null                $integrationId  Integration used, when it still exists.
     * @param integer                     $apiTokenId     API token used.
     * @param string                      $recipient      The `to` address of the attempt.
     * @param IntegrationRequestLogStatus $status         Outcome of the send.
     *
     * @return IntegrationRequestLog
     *
     * @throws PDOException   When the statement fails.
     * @throws LogicException When the inserted row cannot be read back.
     */
    public function create(
        int $organizationId,
        ?int $integrationId,
        int $apiTokenId,
        string $recipient,
        IntegrationRequestLogStatus $status,
    ): IntegrationRequestLog {
        $this->pdo->prepare(
            'INSERT INTO integration_request_logs'
            . ' (organization_id, integration_id, api_token_id, recipient, status)'
            . ' VALUES (:organization_id, :integration_id, :api_token_id, :recipient, :status)',
        )->execute([
            'organization_id' => $organizationId,
            'integration_id' => $integrationId,
            'api_token_id' => $apiTokenId,
            'recipient' => $recipient,
            'status' => $status->value,
        ]);

        $id = (int) $this->pdo->lastInsertId();

        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM integration_request_logs WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false
            ? throw new LogicException("Integration request log {$id} was inserted but cannot be read back.")
            : IntegrationRequestLog::fromRow($row);
    }

    /**
     * Searches the organization's log rows, newest first (`created_at` descending, `id`
     * descending as a tiebreaker), optionally filtered by integration, with the total count of
     * matching rows regardless of pagination.
     *
     * @param integer      $organizationId Owning organization.
     * @param integer|null $integrationId  Filter by integration, or null for no filter.
     * @param integer      $page           Page number (1-based), already validated positive.
     * @param integer      $perPage        Page size, already validated positive.
     *
     * @return array{logs: list<IntegrationRequestLogOverview>, totalCount: integer}
     *
     * @throws PDOException When a statement fails.
     */
    public function search(int $organizationId, ?int $integrationId, int $page, int $perPage): array
    {
        $filter = $integrationId === null ? '' : ' AND l.integration_id = :integration_id';
        $parameters = ['organization_id' => $organizationId];

        if ($integrationId !== null) {
            $parameters['integration_id'] = $integrationId;
        }

        $countStatement = $this->pdo->prepare('SELECT COUNT(*) ' . self::SEARCH_BASE . $filter);
        $countStatement->execute($parameters);
        $totalCount = (int) $countStatement->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT l.id, l.organization_id, l.integration_id, l.api_token_id, l.recipient, l.status,'
            . ' l.created_at, i.slug AS integration_slug ' . self::SEARCH_BASE . $filter
            . ' ORDER BY l.created_at DESC, l.id DESC LIMIT :per_page OFFSET :offset',
        );

        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value, PDO::PARAM_INT);
        }

        $statement->bindValue('per_page', $perPage, PDO::PARAM_INT);
        $statement->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'logs' => array_map(
                static fn (array $row): IntegrationRequestLogOverview => IntegrationRequestLogOverview::fromRow($row),
                $statement->fetchAll(PDO::FETCH_ASSOC),
            ),
            'totalCount' => $totalCount,
        ];
    }
}
