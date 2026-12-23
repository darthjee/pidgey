<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use Pidgey\Auth\AuthenticatedUser;
use Pidgey\Container;
use Pidgey\Http\IntegrationRequestLogPayload;
use Pidgey\Http\IntegrationRequestLogSearchRules;
use Pidgey\Http\JsonResponse;
use Pidgey\Http\ProcessingRequest;
use Pidgey\Http\RequestHandler;
use Pidgey\Http\Response;
use Pidgey\Http\ValidationFailedException;
use Pidgey\Model\IntegrationRequestLogOverview;
use Pidgey\Repository\IntegrationRequestLogRepository;
use Throwable;

/**
 * `POST /integration-request-logs/search.json`, gated (see
 * `api/endpoints/pidgey-admin/integration-request-logs.md`).
 *
 * The organization is always the gate's. A read, like every other list endpoint: no admin
 * check, no operator log line.
 */
final class IntegrationRequestLogsHandler extends RequestHandler
{
    /**
     * Builds the handler.
     *
     * @param IntegrationRequestLogRepository $logs The `integration_request_logs` repository.
     */
    public function __construct(private readonly IntegrationRequestLogRepository $logs)
    {
    }

    /**
     * Builds the handler from the request's container.
     *
     * @param Container $container The request's container.
     *
     * @return static
     */
    public static function build(Container $container): static
    {
        return new self($container->integrationRequestLogRepository());
    }

    /**
     * Validates the body, searches the organization's log rows and answers `201` with the page
     * and the pagination metadata.
     *
     * @param ProcessingRequest $request The request being dispatched, with its AuthenticatedUser.
     *
     * @return Response
     *
     * @throws ValidationFailedException When the body is invalid.
     * @throws Throwable                 When the query fails (answered `500`).
     */
    protected function process(ProcessingRequest $request): Response
    {
        $user = $request->require(AuthenticatedUser::class);
        $fields = IntegrationRequestLogSearchRules::validate($request->request()->json());
        $page = $fields['page'];
        $perPage = $fields['perPage'];

        $result = $this->logs->search($user->organizationId(), $fields['integrationId'], $page, $perPage);
        $totalCount = $result['totalCount'];
        $items = array_map(self::toPayload(...), $result['logs']);

        return new JsonResponse(
            [
                'requestLogs' => $items,
                'pagination' => [
                    'page' => $page,
                    'perPage' => $perPage,
                    'totalCount' => $totalCount,
                    'totalPages' => (int) ceil($totalCount / $perPage),
                ],
            ],
            201,
        );
    }

    /**
     * Wraps one log row as its response item.
     *
     * @param IntegrationRequestLogOverview $overview The log row and the integration's current slug.
     *
     * @return IntegrationRequestLogPayload
     */
    private static function toPayload(IntegrationRequestLogOverview $overview): IntegrationRequestLogPayload
    {
        return new IntegrationRequestLogPayload($overview);
    }
}
