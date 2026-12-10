<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use Pidgey\Http\OperatorLog;

/**
 * `POST /integrations/:id/enable.json` (gated): turns the integration on; idempotent.
 */
final class IntegrationEnableHandler extends IntegrationStateHandler
{
    /**
     * Returns true.
     *
     * @return boolean
     */
    protected function enabled(): bool
    {
        return true;
    }

    /**
     * Returns `integration-enable`.
     *
     * @return string
     */
    protected function action(): string
    {
        return OperatorLog::INTEGRATION_ENABLE;
    }
}
