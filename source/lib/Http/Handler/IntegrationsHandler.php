<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use Pidgey\Auth\AuthenticatedUser;
use Pidgey\Container;
use Pidgey\Http\IntegrationPayload;
use Pidgey\Http\JsonResponse;
use Pidgey\Http\ProcessingRequest;
use Pidgey\Http\RequestHandler;
use Pidgey\Http\Response;
use Pidgey\Model\IntegrationOverview;
use Pidgey\Repository\IntegrationRepository;
use Throwable;

/**
 * `GET /integrations.json`, gated: the organization's integrations, read-only (see
 * `api/endpoints/pidgey-admin/integrations.md`).
 */
final class IntegrationsHandler extends RequestHandler
{
    /**
     * Builds the handler.
     *
     * @param IntegrationRepository $integrations The `integrations` repository.
     */
    public function __construct(private readonly IntegrationRepository $integrations)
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
        return new self($container->integrationRepository());
    }

    /**
     * Answers `200` with every integration of the organization, in id order.
     *
     * @param ProcessingRequest $request The request being dispatched, with its AuthenticatedUser.
     *
     * @return Response
     *
     * @throws Throwable When the query fails (answered `500`).
     */
    protected function process(ProcessingRequest $request): Response
    {
        $user = $request->require(AuthenticatedUser::class);
        $items = array_map(
            static fn (IntegrationOverview $overview): IntegrationPayload => new IntegrationPayload($overview),
            $this->integrations->listByOrganization($user->organizationId()),
        );

        return new JsonResponse(['integrations' => $items], 200);
    }
}
