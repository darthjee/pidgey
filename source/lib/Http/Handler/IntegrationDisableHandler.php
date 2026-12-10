<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use Pidgey\Http\OperatorLog;

/**
 * `POST /integrations/:id/disable.json` (gated): turns the integration off; idempotent.
 */
final class IntegrationDisableHandler extends IntegrationStateHandler
{
    /**
     * Returns false.
     *
     * @return boolean
     */
    protected function enabled(): bool
    {
        return false;
    }

    /**
     * Returns `integration-disable`.
     *
     * @return string
     */
    protected function action(): string
    {
        return OperatorLog::INTEGRATION_DISABLE;
    }
}
