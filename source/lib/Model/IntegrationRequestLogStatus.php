<?php

declare(strict_types=1);

namespace Pidgey\Model;

/**
 * Outcome of a send attempt (`integration_request_logs.status`); each case's value is the
 * database value.
 */
enum IntegrationRequestLogStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
}
