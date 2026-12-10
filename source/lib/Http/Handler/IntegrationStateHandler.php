<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use PDOException;
use Pidgey\Auth\AuthenticatedUser;
use Pidgey\Container;
use Pidgey\Http\BadRequestException;
use Pidgey\Http\IntegrationPayload;
use Pidgey\Http\JsonResponse;
use Pidgey\Http\NotFoundException;
use Pidgey\Http\OperatorLog;
use Pidgey\Http\PathId;
use Pidgey\Http\ProcessingRequest;
use Pidgey\Http\RequestHandler;
use Pidgey\Http\Response;
use Pidgey\Repository\IntegrationRepository;

/**
 * Shared flow of `POST /integrations/:id/enable.json` and `…/disable.json`, gated.
 *
 * A single-row update of `enabled`, with no organization lock; no other integration and no
 * connection is changed. Idempotent, and every successful call writes its operator log line,
 * repeats included. The body is ignored.
 */
abstract class IntegrationStateHandler extends RequestHandler
{
    /**
     * Builds the handler.
     *
     * @param IntegrationRepository $integrations The `integrations` repository.
     * @param OperatorLog           $operatorLog  Writes the operator log line.
     */
    final public function __construct(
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
        return new static($container->integrationRepository(), $container->operatorLog());
    }

    /**
     * Sets the integration's `enabled` flag and answers `200` with the reloaded item.
     *
     * @param ProcessingRequest $request The request being dispatched, with its AuthenticatedUser.
     *
     * @return Response
     *
     * @throws BadRequestException When the `:id` is malformed.
     * @throws NotFoundException   When no integration of the organization has this id.
     * @throws PDOException        When a statement fails.
     */
    protected function process(ProcessingRequest $request): Response
    {
        $id = PathId::parse($request, IntegrationHandler::NOT_FOUND);
        $user = $request->require(AuthenticatedUser::class);
        $organizationId = $user->organizationId();

        // An unknown or foreign id matches no row, so the read back is what answers 404.
        $this->integrations->setEnabled($organizationId, $id, $this->enabled());
        $overview = $this->integrations->findOverview($organizationId, $id)
            ?? throw new NotFoundException(IntegrationHandler::NOT_FOUND);

        $this->operatorLog->record($this->action(), $user->id, $organizationId, $id);

        return new JsonResponse(['integration' => new IntegrationPayload($overview)], 200);
    }

    /**
     * Returns the value of `enabled` this route sets.
     *
     * @return boolean
     */
    abstract protected function enabled(): bool;

    /**
     * Returns the operator log action name.
     *
     * @return string
     */
    abstract protected function action(): string;
}
