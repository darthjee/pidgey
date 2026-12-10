<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http\Handler;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use Pidgey\Http\Handler\IntegrationHandler;
use Pidgey\Http\OperatorLog;
use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\PdoFactory;
use Pidgey\Repository\ApiTokenRepository;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Repository\SmtpConnectionRepository;
use Pidgey\Tests\Support\LockHookPdo;
use Pidgey\Tests\Support\SmtpConnectionEndpointTestCase;

/**
 * `DELETE /integrations/:id.json` through the real routes, including its races with a token
 * creation.
 */
#[CoversClass(IntegrationHandler::class)]
#[CoversClass(IntegrationRepository::class)]
#[CoversClass(ApiTokenRepository::class)]
#[CoversClass(SmtpConnectionRepository::class)]
final class IntegrationDeleteTest extends SmtpConnectionEndpointTestCase
{
    private const LOCK_HOLDER = __DIR__ . '/../../../fixtures/scripts/integration-lock-holder.php';

    private const IN_USE_MESSAGE = 'The integration is linked to active API tokens';

    public function testANonRevokedTokenBlocksTheDeletionAndNothingChanges(): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId);
        $this->fixtures->smtpConnection(active: true, integrationId: $id);
        $this->link($user->organizationId, $id, '2026-03-02 10:00:00');
        $this->link($user->organizationId, $id);

        $response = $this->send($user, 'DELETE', "/integrations/{$id}.json");

        $this->assertError($response, 409, 'INTEGRATION_IN_USE', self::IN_USE_MESSAGE);
        $this->assertSame(
            [1, 1, 2],
            [$this->rowCount('integrations'), $this->rowCount('smtp_connections'),
                $this->rowCount('api_token_integrations')],
        );
        $this->assertSame([], $this->operatorLines());
    }

    public function testRemovesRevokedLinksConnectionsAndTheIntegrationOnly(): void
    {
        $user = $this->account();
        $organizationId = $user->organizationId;
        $id = $this->fixtures->integration($organizationId);
        $kept = $this->fixtures->integration($organizationId);
        $this->fixtures->smtpConnection(active: true, integrationId: $id);
        $this->fixtures->smtpConnection(integrationId: $id);
        $keptConnection = $this->fixtures->smtpConnection(active: true, integrationId: $kept);
        $token = $this->link($organizationId, $id, '2026-03-02 10:00:00');
        $this->fixtures->apiTokenIntegration($token, $kept);

        $response = $this->send($user, 'DELETE', "/integrations/{$id}.json");

        $this->assertSame(204, $response->status(), $response->body());
        $this->assertSame('', $response->body());
        $remaining = $this->row('integrations', 'organization_id', $organizationId);
        $this->assertSame((string) $kept, (string) $remaining['id']);
        $this->assertSame([$keptConnection], $this->activeIds($organizationId));
        $this->assertSame(1, $this->rowCount('smtp_connections'));
        $link = $this->row('api_token_integrations', 'api_token_id', $token);
        $this->assertSame((string) $kept, (string) $link['integration_id']);
        $this->assertSame(1, $this->rowCount('api_tokens'));
        $this->assertOperatorLogged(OperatorLog::INTEGRATION_DELETE, $user, $id);
    }

    public function testATokenCreatedBeforeTheLockMakesTheDeletionAnswer409(): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId);
        $config = DatabaseConfig::fromEnv();
        $factory = new PdoFactory();
        $hooked = new LockHookPdo($factory->dsn($config, true), $config->user, $config->password, $factory->options());
        $hooked->beforeNextLock(function () use ($user, $id): void {
            $created = $this->send($user, 'POST', '/api-tokens.json', [
                'name' => 'racing',
                'scopes' => ['send'],
                'integrationIds' => [$id],
            ]);
            $this->assertSame(201, $created->status(), $created->body());
        });

        $response = $this->send($user, 'DELETE', "/integrations/{$id}.json", [], [], static fn (): PDO => $hooked);

        $this->assertError($response, 409, 'INTEGRATION_IN_USE', self::IN_USE_MESSAGE);
        $this->assertSame(1, $this->rowCount('integrations'));
    }

    public function testADeletionWaitsForAnUncommittedTokenCreationAndAnswers409(): void
    {
        $user = $this->account();
        $organizationId = $user->organizationId;
        $id = $this->fixtures->integration($organizationId);
        $token = $this->fixtures->apiToken(organizationId: $organizationId);
        $process = proc_open(
            [PHP_BINARY, self::LOCK_HOLDER, (string) $organizationId, (string) $id, '1000', 'link', (string) $token],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        stream_set_timeout($pipes[1], 10);
        $this->assertSame("LOCKED\n", fgets($pipes[1]));
        $started = microtime(true);

        $response = $this->send($user, 'DELETE', "/integrations/{$id}.json");

        $waited = microtime(true) - $started;
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $stderr);
        $this->assertError($response, 409, 'INTEGRATION_IN_USE', self::IN_USE_MESSAGE);
        $this->assertGreaterThanOrEqual(0.5, $waited);
        $this->assertSame(1, $this->rowCount('api_token_integrations'));
    }

    private function link(int $organizationId, int $integrationId, ?string $revokedAt = null): int
    {
        $token = $this->fixtures->apiToken(organizationId: $organizationId, revokedAt: $revokedAt);
        $this->fixtures->apiTokenIntegration($token, $integrationId);

        return $token;
    }
}
