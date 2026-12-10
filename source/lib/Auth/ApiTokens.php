<?php

declare(strict_types=1);

namespace Pidgey\Auth;

use JsonException;
use LogicException;
use PDOException;
use Pidgey\Http\ApiTokenRules;
use Pidgey\Http\ValidationFailedException;
use Pidgey\Infra\Transaction;
use Pidgey\Model\ApiToken;
use Pidgey\Repository\ApiTokenRepository;
use Pidgey\Repository\IntegrationRepository;
use Random\RandomException;
use Throwable;

/**
 * Lists, creates and revokes the API tokens of an organization.
 *
 * The plain token is generated here, shown once through CreatedApiToken, and only its SHA-256
 * digest is stored.
 */
final class ApiTokens
{
    /**
     * Builds the service.
     *
     * @param ApiTokenRepository    $repository   The `api_tokens` repository.
     * @param IntegrationRepository $integrations The `integrations` repository.
     * @param Transaction           $transaction  Writes a token and its links atomically.
     */
    public function __construct(
        private readonly ApiTokenRepository $repository,
        private readonly IntegrationRepository $integrations,
        private readonly Transaction $transaction,
    ) {
    }

    /**
     * Lists the tokens of an organization, revoked ones included, ordered by id, each with its
     * linked integrations.
     *
     * @param integer $organizationId Organization the tokens belong to.
     *
     * @return ListedApiToken[]
     *
     * @phpstan-return list<ListedApiToken>
     *
     * @throws PDOException When a statement fails.
     */
    public function list(int $organizationId): array
    {
        $tokens = $this->repository->listByOrganization($organizationId);
        $integrations = $this->repository->integrationsByToken(
            $organizationId,
            array_map(static fn (ApiToken $token): int => $token->id, $tokens),
        );

        return array_map(
            static fn (ApiToken $token): ListedApiToken => new ListedApiToken(
                $token,
                $integrations[$token->id] ?? [],
            ),
            $tokens,
        );
    }

    /**
     * Creates a token linked to exactly the given integrations, all in one transaction. The
     * integrations are locked `FOR SHARE` and must all belong to the organization.
     *
     * Name and scopes are already validated, and the integration ids de-duplicated; whether they
     * exist is checked here.
     *
     * @param integer  $organizationId Organization the token belongs to.
     * @param string   $name           Label shown in the UI.
     * @param string[] $scopes         Scope names granted to the token.
     * @param int[]    $integrationIds Distinct ids of the integrations to link.
     *
     * @phpstan-param list<string> $scopes
     * @phpstan-param list<int>    $integrationIds
     *
     * @return CreatedApiToken
     *
     * @throws ValidationFailedException When the list is empty, an id is not an integration of
     *                                   the organization, or there are more ids than one lookup
     *                                   can take; nothing is created.
     * @throws RandomException           When no source of randomness is available.
     * @throws JsonException             When the scopes cannot be encoded as JSON.
     * @throws PDOException              When a statement fails.
     * @throws LogicException            When an inserted row cannot be read back or linked, or a
     *                                   transaction is already active.
     * @throws Throwable                 Whatever else a step throws; the create is rolled back.
     */
    public function create(
        int $organizationId,
        string $name,
        array $scopes,
        array $integrationIds,
    ): CreatedApiToken {
        // A technical bound, not a product cap: it answers like any unusable list, not with a 500.
        if (count($integrationIds) > IntegrationRepository::MAX_LOOKUP_IDS) {
            throw new ValidationFailedException([ApiTokenRules::INTEGRATION_IDS_INVALID]);
        }

        $plain = ApiTokenValue::generate();
        $digest = ApiTokenValue::hash($plain);
        $created = $this->transaction->run(
            function () use ($organizationId, $name, $digest, $scopes, $integrationIds): ListedApiToken {
                $found = $this->integrations->lockIdsInOrganization($organizationId, $integrationIds);

                if ($found === [] || count($found) !== count($integrationIds)) {
                    throw new ValidationFailedException([ApiTokenRules::INTEGRATION_IDS_INVALID]);
                }

                $token = $this->repository->create($organizationId, $name, ApiTokenValue::PREFIX, $digest, $scopes);

                foreach ($found as $integrationId) {
                    $this->repository->linkIntegration($organizationId, $token->id, $integrationId);
                }

                return new ListedApiToken(
                    $token,
                    $this->repository->integrationsByToken($organizationId, [$token->id])[$token->id] ?? [],
                );
            },
        );

        return new CreatedApiToken($created->apiToken, $plain, $created->integrations);
    }

    /**
     * Revokes a token of an organization.
     *
     * @param integer $organizationId Organization the token must belong to.
     * @param integer $id             Token id.
     *
     * @return ApiTokenRevokeOutcome
     *
     * @throws PDOException When a statement fails.
     */
    public function revoke(int $organizationId, int $id): ApiTokenRevokeOutcome
    {
        if ($this->repository->revoke($organizationId, $id)) {
            return ApiTokenRevokeOutcome::Revoked;
        }

        return $this->repository->findInOrganization($organizationId, $id) === null
            ? ApiTokenRevokeOutcome::NotFound
            : ApiTokenRevokeOutcome::AlreadyRevoked;
    }
}
