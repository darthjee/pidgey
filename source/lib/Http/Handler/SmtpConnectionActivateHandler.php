<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use Pidgey\Http\OperatorLog;

/**
 * `POST /smtp-connections/:id/activate.json` (gated): makes the connection the only active
 * connection of its integration; idempotent (see
 * `api/endpoints/pidgey-admin/smtp-connections.md#post-smtp-connectionsidactivatejson`).
 *
 * Every other connection of the integration is deactivated before the target is activated, under
 * the integration lock, so the unique index on `active_integration_id` is never hit (a violation
 * is a bug and answers `500`). Other integrations are not touched.
 */
final class SmtpConnectionActivateHandler extends SmtpConnectionStateHandler
{
    /**
     * Deactivates every other connection of the integration, then activates the target.
     *
     * @param integer $integrationId Integration holding the connection.
     * @param integer $id            Connection id.
     *
     * @return void
     */
    protected function apply(int $integrationId, int $id): void
    {
        $this->connections->activate($integrationId, $id);
    }

    /**
     * Returns `smtp-connection-activate`.
     *
     * @return string
     */
    protected function action(): string
    {
        return OperatorLog::SMTP_CONNECTION_ACTIVATE;
    }
}
