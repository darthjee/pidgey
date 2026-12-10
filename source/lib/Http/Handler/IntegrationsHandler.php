<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use LogicException;
use Pidgey\Auth\AuthenticatedUser;
use Pidgey\Container;
use Pidgey\Http\IntegrationPayload;
use Pidgey\Http\IntegrationRules;
use Pidgey\Http\JsonResponse;
use Pidgey\Http\OperatorLog;
use Pidgey\Http\ProcessingRequest;
use Pidgey\Http\RequestHandler;
use Pidgey\Http\Response;
use Pidgey\Http\ValidationFailedException;
use Pidgey\Model\IntegrationOverview;
use Pidgey\Repository\IntegrationRepository;
use Throwable;

/**
 * `GET /integrations.json` (list) and `POST /integrations.json` (create), gated (see
 * `api/endpoints/pidgey-admin/integrations.md`).
 *
 * The organization is always the gate's. A created integration is enabled and has no SMTP
 * connection.
 */
final class IntegrationsHandler extends RequestHandler
{
    /**
     * Builds the handler.
     *
     * @param IntegrationRepository $integrations The `integrations` repository.
     * @param OperatorLog           $operatorLog  Writes the operator log line.
     */
    public function __construct(
        private readonly IntegrationRepository $integrations,
        private readonly OperatorLog $operatorLog,
    ) {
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
        return new self($container->integrationRepository(), $container->operatorLog());
    }

    /**
     * Lists the organization's integrations, or creates one.
     *
     * @param ProcessingRequest $request The request being dispatched, with its AuthenticatedUser.
     *
     * @return Response
     *
     * @throws ValidationFailedException When the create body is invalid or the slug is used.
     * @throws LogicException            When the route's method is neither GET nor POST.
     * @throws Throwable                 When a query fails (answered `500`).
     */
    protected function process(ProcessingRequest $request): Response
    {
        $user = $request->require(AuthenticatedUser::class);

        return match ($request->method()) {
            'GET' => $this->list($user),
            'POST' => $this->create($request, $user),
            default => throw new LogicException('Unsupported method ' . $request->method()),
        };
    }

    /**
     * Answers `200` with every integration of the organization, in id order.
     *
     * @param AuthenticatedUser $user The caller.
     *
     * @return Response
     */
    private function list(AuthenticatedUser $user): Response
    {
        $items = array_map(
            static fn (IntegrationOverview $overview): IntegrationPayload => new IntegrationPayload($overview),
            $this->integrations->listByOrganization($user->organizationId()),
        );

        return new JsonResponse(['integrations' => $items], 200);
    }

    /**
     * Validates the body and creates the integration; answers `201` with the item.
     *
     * @param ProcessingRequest $request The request being dispatched.
     * @param AuthenticatedUser $user    The caller.
     *
     * @return Response
     *
     * @throws ValidationFailedException When the body is invalid or the slug is used.
     * @throws Throwable                 When the insert fails.
     */
    private function create(ProcessingRequest $request, AuthenticatedUser $user): Response
    {
        $fields = IntegrationRules::forCreate($request->request()->json());
        $organizationId = $user->organizationId();

        $integration = $this->integrations->create($organizationId, $fields['slug'], $fields['name'])
            ?? throw new ValidationFailedException([IntegrationRules::SLUG_TAKEN]);

        $this->operatorLog->record(OperatorLog::INTEGRATION_CREATE, $user->id, $organizationId, $integration->id);

        return new JsonResponse(
            ['integration' => new IntegrationPayload(new IntegrationOverview($integration, null))],
            201,
        );
    }
}
