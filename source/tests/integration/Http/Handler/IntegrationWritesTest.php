<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http\Handler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Pidgey\Auth\Gate;
use Pidgey\Http\Handler\IntegrationHandler;
use Pidgey\Http\Handler\IntegrationsHandler;
use Pidgey\Http\IntegrationPayload;
use Pidgey\Http\IntegrationRules;
use Pidgey\Http\OperatorLog;
use Pidgey\Http\PathId;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Tests\Support\SmtpConnectionEndpointTestCase;

/**
 * `POST /integrations.json` and `GET` / `PATCH /integrations/:id.json` through the real routes.
 */
#[CoversClass(IntegrationsHandler::class)]
#[CoversClass(IntegrationHandler::class)]
#[CoversClass(IntegrationRules::class)]
#[CoversClass(IntegrationPayload::class)]
#[CoversClass(IntegrationRepository::class)]
final class IntegrationWritesTest extends SmtpConnectionEndpointTestCase
{
    private const NOT_FOUND = 'Integration not found';

    private const ITEM_KEYS = ['id', 'slug', 'name', 'enabled', 'activeSmtpConnectionId', 'createdAt', 'updatedAt'];

    public function testCreatesAnEnabledIntegrationWithoutAConnection(): void
    {
        $user = $this->account();

        $response = $this->send($user, 'POST', '/integrations.json', [
            'name' => ' Newsletter ',
            'slug' => 'newsletter',
            'enabled' => false,
        ]);

        $this->assertSame(201, $response->status(), $response->body());
        $item = self::json($response)['integration'];
        $this->assertSame(self::ITEM_KEYS, array_keys($item));
        $this->assertSame(
            ['newsletter', 'Newsletter', true, null],
            [$item['slug'], $item['name'], $item['enabled'], $item['activeSmtpConnectionId']],
        );
        $this->assertOperatorLogged(OperatorLog::INTEGRATION_CREATE, $user, $item['id']);
    }

    public function testAUsedSlugAnswers400AndTheSameSlugElsewhereIsAccepted(): void
    {
        $user = $this->account();
        $this->fixtures->integration($user->organizationId, 'invoices', enabled: false);
        $body = ['name' => 'Invoices', 'slug' => 'invoices'];

        $duplicate = $this->send($user, 'POST', '/integrations.json', $body);

        $this->assertValidationFailed($duplicate, [IntegrationRules::SLUG_TAKEN]);
        $this->assertSame(1, $this->rowCount('integrations'));
        $this->assertSame([], $this->operatorLines());

        $elsewhere = $this->send($this->account(), 'POST', '/integrations.json', $body);

        $this->assertSame(201, $elsewhere->status(), $elsewhere->body());
    }

    public function testAnInvalidBodyCreatesNothing(): void
    {
        $response = $this->send($this->account(), 'POST', '/integrations.json', ['slug' => 'Upper']);

        $this->assertValidationFailed($response, [
            'name should not be empty',
            'slug must contain only lowercase letters, digits and hyphens',
        ]);
        $this->assertSame(0, $this->rowCount('integrations'));
    }

    public function testReadsOneIntegrationWithItsActiveConnection(): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');
        $active = $this->fixtures->smtpConnection(active: true, integrationId: $id);

        $response = $this->send($user, 'GET', self::path($id));

        $this->assertSame(200, $response->status(), $response->body());
        $item = self::json($response)['integration'];
        $this->assertSame(self::ITEM_KEYS, array_keys($item));
        $this->assertSame([$id, $active], [$item['id'], $item['activeSmtpConnectionId']]);
        $this->assertSame([], $this->operatorLines());
    }

    public function testRenamesOnlyTheNameAndLogsTheField(): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');

        $response = $this->send($user, 'PATCH', self::path($id), [
            'name' => ' Receipts ',
            'slug' => null,
            'enabled' => false,
        ]);

        $this->assertSame(200, $response->status(), $response->body());
        $item = self::json($response)['integration'];
        $this->assertSame(['invoices', 'Receipts', true], [$item['slug'], $item['name'], $item['enabled']]);
        $this->assertOperatorLogged(OperatorLog::INTEGRATION_UPDATE, $user, $id, ['name']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unchangingBodies(): array
    {
        return [
            'empty' => [[]],
            'null slug' => [['slug' => null]],
            'same name' => [['name' => ' Invoices ']],
            'enabled only' => [['enabled' => false]],
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('unchangingBodies')]
    public function testAPatchChangingNothingAnswers200WithoutALogLine(array $body): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');
        $before = $this->row('integrations', 'id', $id);

        $response = $this->send($user, 'PATCH', self::path($id), $body);

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame($before, $this->row('integrations', 'id', $id));
        $this->assertSame([], $this->operatorLines());
    }

    public function testASlugOnPatchAnswers400AndChangesNothing(): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');
        $before = $this->row('integrations', 'id', $id);

        $response = $this->send($user, 'PATCH', self::path($id), ['name' => 'Other', 'slug' => 'invoices']);

        $this->assertValidationFailed($response, [IntegrationRules::SLUG_IMMUTABLE]);
        $this->assertSame($before, $this->row('integrations', 'id', $id));
        $this->assertSame([], $this->operatorLines());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function idRoutes(): array
    {
        return [
            'read' => ['GET', '.json'],
            'rename' => ['PATCH', '.json'],
            'delete' => ['DELETE', '.json'],
            'enable' => ['POST', '/enable.json'],
            'disable' => ['POST', '/disable.json'],
        ];
    }

    #[DataProvider('idRoutes')]
    public function testForeignUnknownAndHugeIdsAnswer404(string $method, string $suffix): void
    {
        $foreign = $this->fixtures->integration($this->account()->organizationId, enabled: $suffix === '/disable.json');
        $before = $this->row('integrations', 'id', $foreign);
        $user = $this->account();

        foreach ([(string) $foreign, (string) ($foreign + 1000), '99999999999999999999'] as $raw) {
            $response = $this->send($user, $method, "/integrations/{$raw}{$suffix}", ['name' => 'Hijacked']);

            $this->assertError($response, 404, 'NOT_FOUND', self::NOT_FOUND);
        }

        $this->assertSame($before, $this->row('integrations', 'id', $foreign));
        $this->assertSame([], $this->operatorLines());
    }

    #[DataProvider('idRoutes')]
    public function testTheGateComesBeforeTheIdAndAMalformedIdAnswers400(string $method, string $suffix): void
    {
        $anonymous = $this->send(null, $method, "/integrations/abc{$suffix}");
        $malformed = $this->send($this->account(), $method, "/integrations/007{$suffix}");

        $this->assertError($anonymous, 401, 'UNAUTHORIZED', Gate::UNAUTHORIZED_MESSAGE);
        $this->assertError($malformed, 400, 'BAD_REQUEST', PathId::MALFORMED);
    }

    #[DataProvider('idRoutes')]
    public function testACrossSiteWriteIsRejected(string $method, string $suffix): void
    {
        $user = $this->account();
        $id = $this->fixtures->integration($user->organizationId, enabled: $suffix === '/disable.json');
        $before = $this->row('integrations', 'id', $id);

        $response = $this->send(
            $user,
            $method,
            "/integrations/{$id}{$suffix}",
            ['name' => 'Hijacked'],
            ['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://evil.example'],
        );

        if ($method === 'GET') {
            $this->assertSame(200, $response->status(), $response->body());

            return;
        }

        $this->assertError($response, 403, 'FORBIDDEN', 'Cross-site request rejected');
        $this->assertSame($before, $this->row('integrations', 'id', $id));
    }

    public function testCreateIsGatedBeforeValidationAndRejectsCrossSite(): void
    {
        $anonymous = $this->send(null, 'POST', '/integrations.json', ['slug' => 'Upper']);
        $crossSite = $this->send(
            $this->account(),
            'POST',
            '/integrations.json',
            ['name' => 'n', 'slug' => 's'],
            ['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://evil.example'],
        );

        $this->assertError($anonymous, 401, 'UNAUTHORIZED', Gate::UNAUTHORIZED_MESSAGE);
        $this->assertError($crossSite, 403, 'FORBIDDEN', 'Cross-site request rejected');
        $this->assertSame(0, $this->rowCount('integrations'));
    }

    private static function path(int $id): string
    {
        return "/integrations/{$id}.json";
    }
}
