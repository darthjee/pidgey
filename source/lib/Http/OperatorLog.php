<?php

declare(strict_types=1);

namespace Pidgey\Http;

use Psr\Log\LoggerInterface;

/**
 * Writes the operator log line of a successful admin state change (see
 * `api/endpoints/pidgey-admin.md#operator-log`).
 *
 * One `info` line per change: the message is the action name, the context holds the acting
 * user's id, the organization id, the changed resource's id (under `connectionId`, also for API
 * token and integration actions) and, for updates, the changed field **names**. Never values,
 * passwords or tokens.
 */
final class OperatorLog
{
    public const SMTP_CONNECTION_CREATE = 'smtp-connection-create';

    public const SMTP_CONNECTION_UPDATE = 'smtp-connection-update';

    public const SMTP_CONNECTION_DELETE = 'smtp-connection-delete';

    public const SMTP_CONNECTION_ACTIVATE = 'smtp-connection-activate';

    public const SMTP_CONNECTION_DEACTIVATE = 'smtp-connection-deactivate';

    public const SMTP_CONNECTION_TEST = 'smtp-connection-test';

    public const API_TOKEN_CREATE = 'api-token-create';

    public const API_TOKEN_REVOKE = 'api-token-revoke';

    public const INTEGRATION_CREATE = 'integration-create';

    public const INTEGRATION_UPDATE = 'integration-update';

    public const INTEGRATION_DELETE = 'integration-delete';

    public const INTEGRATION_ENABLE = 'integration-enable';

    public const INTEGRATION_DISABLE = 'integration-disable';

    /**
     * Builds the log on the application logger.
     *
     * @param LoggerInterface $logger The application logger (LoggerFactory).
     */
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * Writes one operator log line.
     *
     * @param string            $action         Action name, e.g. `smtp-connection-update`.
     * @param integer           $userId         The acting user's id.
     * @param integer           $organizationId The organization's id.
     * @param integer           $connectionId   Id of the SMTP connection, API token or integration.
     * @param list<string>|null $fields         Changed field names (updates only), never values.
     * @param string|null       $outcome        Result code (test emails only), e.g. `sent` or `SMTP_AUTH_FAILED`.
     *
     * @return void
     */
    public function record(
        string $action,
        int $userId,
        int $organizationId,
        int $connectionId,
        ?array $fields = null,
        ?string $outcome = null,
    ): void {
        $context = ['userId' => $userId, 'organizationId' => $organizationId, 'connectionId' => $connectionId];

        if ($fields !== null) {
            $context['fields'] = $fields;
        }

        if ($outcome !== null) {
            $context['outcome'] = $outcome;
        }

        $this->logger->info($action, $context);
    }
}
