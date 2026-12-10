<?php

declare(strict_types=1);

namespace Pidgey\Http\Handler;

use LogicException;
use Pidgey\Auth\AuthenticatedUser;
use Pidgey\Container;
use Pidgey\Crypto\PasswordCipher;
use Pidgey\Http\BadRequestException;
use Pidgey\Http\JsonResponse;
use Pidgey\Http\NotFoundException;
use Pidgey\Http\OperatorLog;
use Pidgey\Http\PathId;
use Pidgey\Http\ProcessingRequest;
use Pidgey\Http\RequestHandler;
use Pidgey\Http\Response;
use Pidgey\Http\SmtpConnectionPayload;
use Pidgey\Http\SmtpConnectionRules;
use Pidgey\Http\ValidationFailedException;
use Pidgey\Infra\Transaction;
use Pidgey\Model\SmtpConnection;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Repository\SmtpConnectionRepository;
use Throwable;

/**
 * `GET` (list) and `POST` (create) `/integrations/:integrationId/smtp-connections.json`, gated
 * (see `api/endpoints/pidgey-admin/smtp-connections.md`).
 *
 * The organization is always the gate's; an unknown, out-of-range or foreign integration answers
 * `404`. A created connection always starts inactive, also in a disabled integration; its
 * password is encrypted with the organization's and the new row's id as associated data, in the
 * create's transaction. The password is never returned nor logged.
 */
final class SmtpConnectionsHandler extends RequestHandler
{
    /**
     * Builds the handler.
     *
     * @param SmtpConnectionRepository $connections  The `smtp_connections` repository.
     * @param IntegrationRepository    $integrations The `integrations` repository.
     * @param Transaction              $transaction  Runs the create atomically.
     * @param PasswordCipher           $cipher       Encrypts the SMTP password.
     * @param OperatorLog              $operatorLog  Writes the operator log line.
     */
    public function __construct(
        private readonly SmtpConnectionRepository $connections,
        private readonly IntegrationRepository $integrations,
        private readonly Transaction $transaction,
        private readonly PasswordCipher $cipher,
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
            $container->smtpConnectionRepository(),
            $container->integrationRepository(),
            $container->transaction(),
            $container->passwordCipher(),
            $container->operatorLog(),
        );
    }

    /**
     * Lists the integration's connections, or creates one in it.
     *
     * @param ProcessingRequest $request The request being dispatched, with its AuthenticatedUser.
     *
     * @return Response
     *
     * @throws BadRequestException       When the `:integrationId` is malformed.
     * @throws NotFoundException         When no integration of the organization has this id.
     * @throws ValidationFailedException When the create body is invalid (every error at once).
     * @throws LogicException            When the route's method is neither GET nor POST.
     * @throws Throwable                 When the create fails (rolled back, answered `500`).
     */
    protected function process(ProcessingRequest $request): Response
    {
        $integrationId = PathId::parse($request, IntegrationHandler::NOT_FOUND, 'integrationId');
        $user = $request->require(AuthenticatedUser::class);

        return match ($request->method()) {
            'GET' => $this->list($user, $integrationId),
            'POST' => $this->create($request, $user, $integrationId),
            default => throw new LogicException('Unsupported method ' . $request->method()),
        };
    }

    /**
     * Answers `200` with every connection of the integration, in id order.
     *
     * @param AuthenticatedUser $user          The caller.
     * @param integer           $integrationId Integration id.
     *
     * @return Response
     *
     * @throws NotFoundException When no integration of the organization has this id.
     */
    private function list(AuthenticatedUser $user, int $integrationId): Response
    {
        if ($this->integrations->findOverview($user->organizationId(), $integrationId) === null) {
            throw new NotFoundException(IntegrationHandler::NOT_FOUND);
        }

        $items = array_map(
            static fn (SmtpConnection $connection): SmtpConnectionPayload => new SmtpConnectionPayload($connection),
            $this->connections->listByIntegration($user->organizationId(), $integrationId),
        );

        return new JsonResponse(['smtpConnections' => $items], 200);
    }

    /**
     * Validates the body and creates the connection, inactive; answers `201` with the item.
     *
     * Ordering, in one transaction: lock the integration `FOR SHARE` (so it cannot be deleted
     * meanwhile), validate, insert in it with no password, encrypt with the new id, store the
     * ciphertext, reload. Any failure rolls the whole create back.
     *
     * @param ProcessingRequest $request       The request being dispatched.
     * @param AuthenticatedUser $user          The caller.
     * @param integer           $integrationId Integration id.
     *
     * @return Response
     *
     * @throws NotFoundException         When no integration of the organization has this id.
     * @throws ValidationFailedException When the body is invalid.
     * @throws Throwable                 When a step of the create fails.
     */
    private function create(ProcessingRequest $request, AuthenticatedUser $user, int $integrationId): Response
    {
        $body = $request->request()->json();
        $organizationId = $user->organizationId();

        $connection = $this->transaction->run(function () use ($body, $organizationId, $integrationId): SmtpConnection {
            if ($this->integrations->lockForShare($organizationId, $integrationId) === null) {
                throw new NotFoundException(IntegrationHandler::NOT_FOUND);
            }

            $fields = SmtpConnectionRules::forCreate($body);
            $created = $this->connections->create(
                $organizationId,
                $integrationId,
                $fields['name'],
                $fields['host'],
                $fields['port'],
                $fields['encryption'],
                $fields['username'],
                null,
                $fields['fromAddress'],
            );

            if ($fields['password'] === null) {
                return $created;
            }

            $this->connections->replaceEncryptedPassword(
                $organizationId,
                $created->id,
                $this->cipher->encrypt($fields['password'], $organizationId, $created->id),
            );

            return $this->connections->findInOrganization($organizationId, $created->id)
                ?? throw new LogicException("SMTP connection {$created->id} vanished during its create.");
        });

        $this->operatorLog->record(
            OperatorLog::SMTP_CONNECTION_CREATE,
            $user->id,
            $organizationId,
            $connection->id,
        );

        return new JsonResponse(['smtpConnection' => new SmtpConnectionPayload($connection)], 201);
    }
}
