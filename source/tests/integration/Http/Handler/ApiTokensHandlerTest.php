<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http\Handler;

use PDO;
use Pidgey\Http\ApiTokenPayload;
use Pidgey\Http\ApiTokenRules;
use Pidgey\Http\Handler\ApiTokensHandler;
use Pidgey\Http\OperatorLog;
use PHPUnit\Framework\Attributes\CoversClass;
use Pidgey\Auth\ApiTokens;
use Pidgey\Repository\ApiTokenRepository;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Tests\Support\SmtpConnectionEndpointTestCase;

/**
 * `GET` and `POST /api-tokens.json` through the real routes.
 */
#[CoversClass(ApiTokensHandler::class)]
#[CoversClass(ApiTokenPayload::class)]
#[CoversClass(ApiTokenRules::class)]
#[CoversClass(ApiTokens::class)]
#[CoversClass(ApiTokenRepository::class)]
#[CoversClass(IntegrationRepository::class)]
final class ApiTokensHandlerTest extends SmtpConnectionEndpointTestCase
{
    private const PATH = '/api-tokens.json';

    private const ITEM_KEYS = [
        'id',
        'name',
        'tokenPrefix',
        'scopes',
        'integrations',
        'createdAt',
        'lastUsedAt',
        'revokedAt',
    ];

    public function testAnEmptyListAnswersAnEmptyArray(): void
    {
        $response = $this->send($this->account(), 'GET', self::PATH);

        $this->assertSame(200, $response->status());
        $this->assertSame('{"apiTokens":[]}', $response->body());
    }

    public function testListsOwnTokensInIdOrderIncludingRevoked(): void
    {
        $user = $this->account();
        $first = $this->fixtures->apiToken(organizationId: $user->organizationId, name: 'One');
        $second = $this->fixtures->apiToken(organizationId: $user->organizationId, revokedAt: '2026-03-02 10:00:00');
        $this->fixtures->apiToken();

        $response = $this->send($user, 'GET', self::PATH);

        $this->assertSame(200, $response->status());
        $items = self::json($response)['apiTokens'];
        $this->assertSame([$first, $second], array_column($items, 'id'));
        $this->assertNull($items[0]['revokedAt']);
        $this->assertSame('2026-03-02T10:00:00.000Z', $items[1]['revokedAt']);

        foreach ($items as $item) {
            $this->assertSame(self::ITEM_KEYS, array_keys($item));
        }

        $this->assertSame([], $this->operatorLines());
    }

    public function testListsTheLinksOfActiveAndRevokedTokensInIntegrationIdOrder(): void
    {
        $user = $this->account();
        $first = $this->fixtures->integration($user->organizationId, 'default', 'Default');
        $second = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');
        $revoked = $this->fixtures->apiToken(organizationId: $user->organizationId, revokedAt: '2026-03-02 10:00:00');
        $active = $this->fixtures->apiToken(organizationId: $user->organizationId);
        $this->fixtures->apiToken(organizationId: $user->organizationId);
        $this->link($revoked, $first);
        $this->link($active, $second);
        $this->link($active, $first);

        $items = self::json($this->send($user, 'GET', self::PATH))['apiTokens'];

        $default = ['id' => $first, 'slug' => 'default', 'name' => 'Default'];
        $invoices = ['id' => $second, 'slug' => 'invoices', 'name' => 'Invoices'];
        $this->assertSame([[$default], [$default, $invoices], []], array_column($items, 'integrations'));
    }

    public function testCreatesATokenAndReturnsThePlainTokenOnce(): void
    {
        $user = $this->account();
        $first = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');
        $second = $this->fixtures->integration($user->organizationId, 'newsletter', 'Newsletter', false);
        $integrations = [
            ['id' => $first, 'slug' => 'invoices', 'name' => 'Invoices'],
            ['id' => $second, 'slug' => 'newsletter', 'name' => 'Newsletter'],
        ];

        $response = $this->send($user, 'POST', self::PATH, [
            'name' => ' Moria ',
            'scopes' => ['send', 'send'],
            'integrationIds' => [$second, $first, $second],
        ]);

        $this->assertSame(201, $response->status(), $response->body());
        $item = self::json($response)['apiToken'];
        $this->assertSame([...self::ITEM_KEYS, 'token'], array_keys($item));
        $this->assertSame('Moria', $item['name']);
        $this->assertSame('pdg_', $item['tokenPrefix']);
        $this->assertSame(['send'], $item['scopes']);
        $this->assertMatchesRegularExpression('/^pdg_[0-9a-f]{64}$/', $item['token']);
        $row = $this->row('api_tokens', 'id', $item['id']);
        $this->assertSame(hash('sha256', $item['token']), $row['token_hash']);
        $this->assertSame($user->organizationId, (int) $row['organization_id']);
        $this->assertSame([$first, $second], $this->linkedIds($item['id']));
        $this->assertSame($integrations, $item['integrations']);

        $list = $this->send($user, 'GET', self::PATH);
        $this->assertStringNotContainsString($item['token'], $list->body());
        $this->assertStringNotContainsString($row['token_hash'], $list->body());
        $this->assertSame($integrations, self::json($list)['apiTokens'][0]['integrations']);

        $lines = $this->operatorLines();
        $this->assertSame(OperatorLog::API_TOKEN_CREATE, $lines[0][0]);
        $this->assertSame($item['id'], $lines[0][1]['connectionId']);
        $this->log->assertNotLogged($item['token']);
        $this->log->assertNotLogged($row['token_hash']);
    }

    public function testAnInvalidBodyReportsEveryErrorAtOnce(): void
    {
        $response = $this->send($this->account(), 'POST', self::PATH, ['name' => '  ', 'scopes' => []]);

        $this->assertValidationFailed($response, [
            'name should not be empty',
            ApiTokenRules::SCOPES_EMPTY,
            ApiTokenRules::INTEGRATION_IDS_NOT_ARRAY,
        ]);
        $this->assertSame([], $this->operatorLines());
    }

    public function testAnUnknownScopeIsRejected(): void
    {
        $response = $this->send(
            $this->account(),
            'POST',
            self::PATH,
            ['name' => 'a', 'scopes' => ['admin'], 'integrationIds' => [1]],
        );

        $this->assertValidationFailed($response, [ApiTokenRules::SCOPES_UNKNOWN]);
    }

    public function testEmptyUnknownAndForeignIdsAnswerTheSameMessageAndCreateNoToken(): void
    {
        $user = $this->account();
        $own = $this->fixtures->integration($user->organizationId);
        $foreign = $this->fixtures->integration();
        $before = $this->countTokens();

        foreach ([[], [$foreign + 1000000], [$foreign], [$own, $foreign], [0], [-1]] as $ids) {
            $response = $this->send(
                $user,
                'POST',
                self::PATH,
                ['name' => 'a', 'scopes' => ['send'], 'integrationIds' => $ids],
            );

            $this->assertValidationFailed(
                $response,
                ["integrationIds must be a non-empty list of the organization's integrations"],
            );
        }

        $this->assertSame($before, $this->countTokens());
        $this->assertSame([], $this->operatorLines());
    }

    public function testAHugeJsonNumberGetsTheIntegerMessage(): void
    {
        $response = $this->send(
            $this->account(),
            'POST',
            self::PATH,
            '{"name":"a","scopes":["send"],"integrationIds":[99999999999999999999]}',
        );

        $this->assertValidationFailed($response, [ApiTokenRules::INTEGRATION_IDS_NOT_INTEGER]);
    }

    public function testAnonymousRequestsAreRejected(): void
    {
        $this->assertSame(401, $this->send(null, 'GET', self::PATH)->status());
        $this->assertSame(401, $this->send(null, 'POST', self::PATH, ['name' => 'a', 'scopes' => ['send']])->status());
    }

    private function link(int $apiTokenId, int $integrationId): void
    {
        $this->fixtures->insert(
            'api_token_integrations',
            ['api_token_id' => $apiTokenId, 'integration_id' => $integrationId],
        );
    }

    private function countTokens(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM api_tokens')?->fetchColumn();
    }

    /**
     * @return list<int> Integration ids the token is linked to, in ascending order.
     */
    private function linkedIds(int $apiTokenId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT integration_id FROM api_token_integrations WHERE api_token_id = ? ORDER BY integration_id',
        );
        $statement->execute([$apiTokenId]);

        return array_map(intval(...), $statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
