<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use LogicException;
use Pidgey\Auth\AuthenticatedUser;
use Pidgey\Container;
use Pidgey\Http\BadRequestException;
use Pidgey\Http\ConflictException;
use Pidgey\Http\IntegrationPayload;
use Pidgey\Http\IntegrationRules;
use Pidgey\Http\JsonResponse;
use Pidgey\Http\NotFoundException;
use Pidgey\Http\OperatorLog;
use Pidgey\Http\PathId;
use Pidgey\Http\ProcessingRequest;
use Pidgey\Http\RequestHandler;
use Pidgey\Http\Response;
use Pidgey\Http\ValidationFailedException;
use Pidgey\Infra\Transaction;
use Pidgey\Model\IntegrationOverview;
use Pidgey\Repository\ApiTokenRepository;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Repository\SmtpConnectionRepository;
use Throwable;

/**
 * `GET`, `PATCH` and `DELETE /integrations/:id.json`, gated (see
 * `api/endpoints/pidgey-admin/integrations.md`).
 *
 * The `:id` is parsed first; an unknown, out-of-range or foreign id answers `404`. Only the name
 * is writable. The delete locks the integration `FOR UPDATE`, which a token creation naming it
 * (`FOR SHARE`) waits for, and refuses while a non-revoked token is linked.
 */
final class IntegrationHandler extends RequestHandler
{
    public const NOT_FOUND = 'Integration not found';

    public const IN_USE_CODE = 'INTEGRATION_IN_USE';

    public const IN_USE_MESSAGE = 'The integration is linked to active API tokens';

    /**
     * Builds the handler.
     *
     * @param IntegrationRepository    $integrations The `integrations` repository.
     * @param ApiTokenRepository       $apiTokens    The token links.
     * @param SmtpConnectionRepository $connections  The `smtp_connections` repository.
     * @param Transaction              $transaction  Runs the update and the delete atomically.
     * @param OperatorLog              $operatorLog  Writes the operator log line.
     */
    public function __construct(
        private readonly IntegrationRepository $integrations,
        private readonly ApiTokenRepository $apiTokens,
        private readonly SmtpConnectionRepository $connections,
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
        return new self(
            $container->integrationRepository(),
            $container->apiTokenRepository(),
            $container->smtpConnectionRepository(),
            $container->transaction(),
            $container->operatorLog(),
        );
    }

    /**
     * Reads, renames or deletes one integration of the caller's organization.
     *
     * @param ProcessingRequest $request The request being dispatched, with its AuthenticatedUser.
     *
     * @return Response
     *
     * @throws BadRequestException       When the `:id` is malformed.
     * @throws NotFoundException         When no integration of the organization has this id.
     * @throws ValidationFailedException When the update body is invalid.
     * @throws ConflictException         When the integration to delete is in use.
     * @throws LogicException            When the route's method is not GET, PATCH or DELETE.
     * @throws Throwable                 When a write fails (rolled back, answered `500`).
     */
    protected function process(ProcessingRequest $request): Response
    {
        $id = PathId::parse($request, self::NOT_FOUND);
        $user = $request->require(AuthenticatedUser::class);

        return match ($request->method()) {
            'GET' => $this->read($user, $id),
            'PATCH' => $this->update($request, $user, $id),
            'DELETE' => $this->delete($user, $id),
            default => throw new LogicException('Unsupported method ' . $request->method()),
        };
    }

    /**
     * Answers `200` with the integration.
     *
     * @param AuthenticatedUser $user The caller.
     * @param integer           $id   Integration id.
     *
     * @return Response
     *
     * @throws NotFoundException When no integration of the organization has this id.
     */
    private function read(AuthenticatedUser $user, int $id): Response
    {
        return self::item(
            $this->integrations->findOverview($user->organizationId(), $id)
                ?? throw new NotFoundException(self::NOT_FOUND),
        );
    }

    /**
     * Renames the integration under its row lock and answers `200` with the reloaded item.
     *
     * Logs `integration-update` only when the name changed.
     *
     * @param ProcessingRequest $request The request being dispatched.
     * @param AuthenticatedUser $user    The caller.
     * @param integer           $id      Integration id.
     *
     * @return Response
     *
     * @throws NotFoundException         When no integration of the organization has this id.
     * @throws ValidationFailedException When the body is invalid.
     * @throws Throwable                 When a step of the update fails.
     */
    private function update(ProcessingRequest $request, AuthenticatedUser $user, int $id): Response
    {
        $body = $request->request()->json();
        $organizationId = $user->organizationId();

        /** @var array{IntegrationOverview, boolean} $result */
        $result = $this->transaction->run(function () use ($body, $organizationId, $id): array {
            $stored = $this->integrations->lockForUpdate($organizationId, $id)
                ?? throw new NotFoundException(self::NOT_FOUND);
            $name = IntegrationRules::forUpdate($body);
            $changed = $name !== null && $name !== $stored->name;

            if ($changed) {
                $this->integrations->rename($organizationId, $id, $name);
            }

            $reloaded = $this->integrations->findOverview($organizationId, $id)
                ?? throw new LogicException("Integration {$id} vanished while locked.");

            return [$reloaded, $changed];
        });
        [$overview, $changed] = $result;

        if ($changed) {
            $this->operatorLog->record(
                OperatorLog::INTEGRATION_UPDATE,
                $user->id,
                $organizationId,
                $id,
                [IntegrationRules::NAME],
            );
        }

        return self::item($overview);
    }

    /**
     * Deletes the integration with its connections and revoked-token links, in one
     * transaction, and answers `204`.
     *
     * @param AuthenticatedUser $user The caller.
     * @param integer           $id   Integration id.
     *
     * @return Response
     *
     * @throws NotFoundException When no integration of the organization has this id.
     * @throws ConflictException When a non-revoked token is linked to it.
     * @throws Throwable         When a step of the delete fails.
     */
    private function delete(AuthenticatedUser $user, int $id): Response
    {
        $organizationId = $user->organizationId();

        $this->transaction->run(function () use ($organizationId, $id): void {
            if ($this->integrations->lockForUpdate($organizationId, $id) === null) {
                throw new NotFoundException(self::NOT_FOUND);
            }

            if ($this->apiTokens->hasActiveTokenLinked($id)) {
                throw new ConflictException(self::IN_USE_MESSAGE, self::IN_USE_CODE);
            }

            $this->apiTokens->deleteLinksOfIntegration($id);
            $this->connections->deleteByIntegration($id);
            $this->integrations->delete($organizationId, $id);
        });

        $this->operatorLog->record(OperatorLog::INTEGRATION_DELETE, $user->id, $organizationId, $id);

        return new Response('', 204);
    }

    /**
     * Builds the `200 { "integration": … }` answer.
     *
     * @param IntegrationOverview $overview The integration.
     *
     * @return Response
     */
    private static function item(IntegrationOverview $overview): Response
    {
        return new JsonResponse(['integration' => new IntegrationPayload($overview)], 200);
    }
}
