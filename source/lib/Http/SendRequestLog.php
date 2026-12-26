<?php

declare(strict_types=1);

namespace Pidgey\Http;

use Pidgey\Auth\AuthenticatedApiToken;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the `send-request` line of one `POST /v1/messages` request (see
 * `api/endpoints/sending.md`).
 *
 * One `info` line per request, successful or not, with the client type and version. It never
 * carries the token, the recipient or any message content.
 */
final class SendRequestLog
{
    private const MESSAGE = 'send-request';

    private const FIRST_ERROR_STATUS = 400;

    /**
     * Builds the log on the application logger.
     *
     * @param LoggerInterface $logger The application logger (LoggerFactory).
     */
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * Writes the line. A failure is swallowed, so it never changes the response.
     *
     * @param Request                    $request  The request.
     * @param Response                   $response The final response.
     * @param AuthenticatedApiToken|null $token    The caller, or null when authentication failed.
     *
     * @return void
     */
    public function record(Request $request, Response $response, ?AuthenticatedApiToken $token): void
    {
        try {
            $identity = ClientIdentity::fromHeader($request->header('User-Agent'));

            $this->logger->info(self::MESSAGE, [
                'client' => $identity->client,
                'clientVersion' => $identity->clientVersion,
                'userAgent' => $identity->userAgent,
                'status' => $response->status(),
                'code' => self::errorCode($response),
                'organizationId' => $token?->organizationId,
                'apiTokenId' => $token?->id,
            ]);
        } catch (Throwable) {
            // The line is diagnostic only: losing it must not affect the request.
        }
    }

    /**
     * Returns `error.code` of an error response body, or null.
     *
     * @param Response $response The final response.
     *
     * @return string|null
     */
    private static function errorCode(Response $response): ?string
    {
        if ($response->status() < self::FIRST_ERROR_STATUS) {
            return null;
        }

        $body = json_decode($response->body(), true);
        $error = is_array($body) ? ($body['error'] ?? null) : null;
        $code = is_array($error) ? ($error['code'] ?? null) : null;

        return is_string($code) ? $code : null;
    }
}
