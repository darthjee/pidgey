<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use LogicException;
use Pidgey\Auth\AuthenticatedUser;
use Pidgey\Container;
use Pidgey\Http\BadRequestException;
use Pidgey\Http\JsonResponse;
use Pidgey\Http\NotFoundException;
use Pidgey\Http\OperatorLog;
use Pidgey\Http\PathId;
use Pidgey\Http\ProcessingRequest;
use Pidgey\Http\RequestHandler;
use Pidgey\Http\Response;
use Pidgey\Http\SmtpConnectionPayload;
use Pidgey\Infra\Transaction;
use Pidgey\Model\SmtpConnection;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Repository\SmtpConnectionRepository;
use Throwable;

/**
 * Shared flow of `POST /smtp-connections/:id/activate.json` and `…/deactivate.json`, gated.
 *
 * In one transaction: find the target connection (`404` when unknown or foreign), lock its
 * integration row `FOR UPDATE`, lock the connection row (`404` when deleted meanwhile), change
 * `active`, reload; then answer `200` with the item and write one operator log line. The body is
 * ignored. The integration lock serializes every activation and deactivation of the
 * integration; the row lock is a locking (current) read, so a DELETE committed after the
 * transaction's snapshot is seen, and it keeps the row from being deleted until the change
 * commits. The reload is a locking read too, so the item reflects the committed row even when
 * the change was a no-op (already active or inactive). Allowed on a disabled integration.
 */
abstract class SmtpConnectionStateHandler extends RequestHandler
{
    /**
     * Builds the handler.
     *
     * @param IntegrationRepository    $integrations The `integrations` repository (row lock).
     * @param SmtpConnectionRepository $connections  The `smtp_connections` repository.
     * @param Transaction              $transaction  Runs the change atomically.
     * @param OperatorLog              $operatorLog  Writes the operator log line.
     */
    final public function __construct(
        private readonly IntegrationRepository $integrations,
        protected readonly SmtpConnectionRepository $connections,
        private readonly Transaction $transaction,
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
        return new static(
            $container->integrationRepository(),
            $container->smtpConnectionRepository(),
            $container->transaction(),
            $container->operatorLog(),
        );
    }

    /**
     * Changes the connection's `active` flag and answers `200` with the reloaded item.
     *
     * @param ProcessingRequest $request The request being dispatched, with its AuthenticatedUser.
     *
     * @return Response
     *
     * @throws BadRequestException When the `:id` is malformed.
     * @throws NotFoundException   When no connection of the organization has this id.
     * @throws LogicException      When a locked connection vanishes (answered `500`).
     * @throws Throwable           When a step fails (rolled back, answered `500`).
     */
    protected function process(ProcessingRequest $request): Response
    {
        $id = PathId::parse($request, SmtpConnectionHandler::NOT_FOUND);
        $user = $request->require(AuthenticatedUser::class);
        $organizationId = $user->organizationId();

        $connection = $this->transaction->run(function () use ($organizationId, $id): SmtpConnection {
            $found = $this->connections->findInOrganization($organizationId, $id)
                ?? throw new NotFoundException(SmtpConnectionHandler::NOT_FOUND);
            $this->integrations->lockForUpdate($organizationId, $found->integrationId);

            // A connection never moves, and a deleted integration takes it along.
            if ($this->connections->lockInOrganization($organizationId, $id) === null) {
                throw new NotFoundException(SmtpConnectionHandler::NOT_FOUND);
            }

            $this->apply($found->integrationId, $id);

            return $this->connections->lockInOrganization($organizationId, $id)
                ?? throw new LogicException("SMTP connection {$id} vanished while locked.");
        });

        $this->operatorLog->record($this->action(), $user->id, $organizationId, $id);

        return new JsonResponse(['smtpConnection' => new SmtpConnectionPayload($connection)], 200);
    }

    /**
     * Changes the `active` flag; runs under the integration lock.
     *
     * @param integer $integrationId Integration holding the connection.
     * @param integer $id            Connection id, known to belong to the organization.
     *
     * @return void
     */
    abstract protected function apply(int $integrationId, int $id): void;

    /**
     * Returns the operator log action name.
     *
     * @return string
     */
    abstract protected function action(): string;
}
