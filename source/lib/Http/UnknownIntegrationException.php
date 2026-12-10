<?php

declare(strict_types=1);

namespace Pidgey\Http;

/**
 * `422 UNKNOWN_INTEGRATION`: the `integration` selector names no integration linked to the API
 * token. The code and message are fixed and never echo the submitted slug, so a slug that does
 * not exist, an unlinked one and one of another organization answer alike.
 */
final class UnknownIntegrationException extends HttpException
{
    public const ERROR_CODE = 'UNKNOWN_INTEGRATION';

    public const ERROR_MESSAGE = 'No integration with this slug is available to this API token';

    /**
     * Builds the exception.
     */
    public function __construct()
    {
        parent::__construct(422, self::ERROR_CODE, self::ERROR_MESSAGE);
    }
}
