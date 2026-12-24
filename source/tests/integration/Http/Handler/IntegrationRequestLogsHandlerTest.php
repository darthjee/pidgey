<?php

declare(strict_types=1);

namespace Pidgey\Tests\Integration\Http\Handler;

use PHPUnit\Framework\Attributes\CoversClass;
use Pidgey\Http\Handler\IntegrationRequestLogsHandler;
use Pidgey\Http\IntegrationRequestLogPayload;
use Pidgey\Http\IntegrationRequestLogSearchRules;
use Pidgey\Model\IntegrationRequestLogOverview;
use Pidgey\Repository\IntegrationRequestLogRepository;
use Pidgey\Tests\Support\SmtpConnectionEndpointTestCase;

/**
 * `POST /integration-request-logs/search.json` through the real routes.
 */
#[CoversClass(IntegrationRequestLogsHandler::class)]
#[CoversClass(IntegrationRequestLogPayload::class)]
#[CoversClass(IntegrationRequestLogSearchRules::class)]
#[CoversClass(IntegrationRequestLogOverview::class)]
#[CoversClass(IntegrationRequestLogRepository::class)]
final class IntegrationRequestLogsHandlerTest extends SmtpConnectionEndpointTestCase
{
    private const PATH = '/integration-request-logs/search.json';

    public function testAnEmptyResultAnswersAnEmptyArrayWithDefaultPagination(): void
    {
        $response = $this->send($this->account(), 'POST', self::PATH);

        $this->assertSame(201, $response->status(), $response->body());
        $this->assertSame(
            ['requestLogs' => [], 'pagination' => ['page' => 1, 'perPage' => 20, 'totalCount' => 0, 'totalPages' => 0]],
            self::json($response),
        );
    }

    public function testReturnsOnlyTheCallersOrganizationsRows(): void
    {
        $user = $this->account();
        $integrationId = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');
        $apiTokenId = $this->fixtures->apiToken($user->organizationId);
        $id = $this->logRow($user->organizationId, $integrationId, $apiTokenId, 'alice@example.com', 'sent');
        $this->logRow($this->fixtures->organization(), null, null, 'bob@example.com', 'sent');

        $response = $this->send($user, 'POST', self::PATH);

        $this->assertSame(201, $response->status(), $response->body());
        $body = self::json($response);
        $this->assertSame(
            [
                [
                    'id' => $id,
                    'integrationId' => $integrationId,
                    'integrationSlug' => 'invoices',
                    'to' => 'alice@example.com',
                    'status' => 'sent',
                    'createdAt' => '2026-01-01T10:00:00.000Z',
                ],
            ],
            $body['requestLogs'],
        );
        $this->assertSame(['page' => 1, 'perPage' => 20, 'totalCount' => 1, 'totalPages' => 1], $body['pagination']);
    }

    public function testIntegrationIdFilterMatchesOnlyItsOwnRows(): void
    {
        $user = $this->account();
        $matching = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');
        $other = $this->fixtures->integration($user->organizationId, 'newsletter', 'Newsletter');
        $apiTokenId = $this->fixtures->apiToken($user->organizationId);
        $this->logRow($user->organizationId, $matching, $apiTokenId, 'alice@example.com', 'sent');
        $this->logRow($user->organizationId, $other, $apiTokenId, 'carol@example.com', 'sent');

        $response = $this->send($user, 'POST', self::PATH, ['integrationId' => $matching]);

        $this->assertSame(201, $response->status(), $response->body());
        $body = self::json($response);
        $this->assertCount(1, $body['requestLogs']);
        $this->assertSame($matching, $body['requestLogs'][0]['integrationId']);
        $this->assertSame(1, $body['pagination']['totalCount']);
    }

    public function testIntegrationIdOfAnotherOrganizationMatchesNothing(): void
    {
        $user = $this->account();
        $foreignIntegrationId = $this->fixtures->integration();

        $response = $this->send($user, 'POST', self::PATH, ['integrationId' => $foreignIntegrationId]);

        $this->assertSame(201, $response->status(), $response->body());
        $this->assertSame([], self::json($response)['requestLogs']);
    }

    public function testDeletedIntegrationsRowsShowNullIntegrationFields(): void
    {
        $user = $this->account();
        $integrationId = $this->fixtures->integration($user->organizationId, 'invoices', 'Invoices');
        $apiTokenId = $this->fixtures->apiToken($user->organizationId);
        $this->logRow($user->organizationId, $integrationId, $apiTokenId, 'alice@example.com', 'sent');
        $this->pdo->prepare('DELETE FROM integrations WHERE id = :id')->execute(['id' => $integrationId]);

        $filtered = $this->send($user, 'POST', self::PATH, ['integrationId' => $integrationId]);
        $unfiltered = $this->send($user, 'POST', self::PATH);

        $this->assertSame([], self::json($filtered)['requestLogs']);
        $item = self::json($unfiltered)['requestLogs'][0];
        $this->assertNull($item['integrationId']);
        $this->assertNull($item['integrationSlug']);
    }

    public function testPageAndPerPageDefaultsAndPagination(): void
    {
        $user = $this->account();
        $apiTokenId = $this->fixtures->apiToken($user->organizationId);

        for ($i = 0; $i < 3; $i++) {
            $this->logRow($user->organizationId, null, $apiTokenId, "user{$i}@example.com", 'sent', $i);
        }

        $firstPage = self::json($this->send($user, 'POST', self::PATH, ['page' => 1, 'perPage' => 2]));
        $secondPage = self::json($this->send($user, 'POST', self::PATH, ['page' => 2, 'perPage' => 2]));
        $pastTheEnd = self::json($this->send($user, 'POST', self::PATH, ['page' => 3, 'perPage' => 2]));

        $this->assertCount(2, $firstPage['requestLogs']);
        $this->assertCount(1, $secondPage['requestLogs']);
        $this->assertSame([], $pastTheEnd['requestLogs']);
        $this->assertSame(
            ['page' => 3, 'perPage' => 2, 'totalCount' => 3, 'totalPages' => 2],
            $pastTheEnd['pagination'],
        );
    }

    public function testInvalidIntegrationIdAnswersValidationFailed(): void
    {
        $response = $this->send($this->account(), 'POST', self::PATH, ['integrationId' => 0]);

        $this->assertValidationFailed($response, ['integrationId must be between 1 and ' . PHP_INT_MAX]);
    }

    public function testInvalidPageAnswersValidationFailed(): void
    {
        $response = $this->send($this->account(), 'POST', self::PATH, ['page' => 0]);

        $this->assertValidationFailed($response, ['page must be between 1 and ' . PHP_INT_MAX]);
    }

    public function testInvalidPerPageAnswersValidationFailed(): void
    {
        $response = $this->send($this->account(), 'POST', self::PATH, ['perPage' => 101]);

        $this->assertValidationFailed($response, ['perPage must be between 1 and 100']);
    }

    public function testAnonymousRequestsAreRejected(): void
    {
        $this->assertSame(401, $this->send(null, 'POST', self::PATH)->status());
    }

    public function testOrdinaryApprovedUserSucceedsWithoutAnAdminCheck(): void
    {
        $user = $this->account(isAdmin: false);

        $this->assertSame(201, $this->send($user, 'POST', self::PATH)->status());
    }

    public function testCrossSiteRequestsAreRejectedBeforeTheGate(): void
    {
        $response = $this->send(
            $this->account(),
            'POST',
            self::PATH,
            [],
            ['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://evil.example'],
        );

        $this->assertError($response, 403, 'FORBIDDEN', 'Cross-site request rejected');
    }

    public function testWritesNoOperatorLogLine(): void
    {
        $this->send($this->account(), 'POST', self::PATH);

        $this->assertSame([], $this->operatorLines());
    }

    /**
     * Inserts a log row directly, with a fixed `created_at` so it can be asserted on.
     */
    private function logRow(
        int $organizationId,
        ?int $integrationId,
        ?int $apiTokenId,
        string $recipient,
        string $status,
        int $secondOffset = 0,
    ): int {
        return $this->fixtures->insert('integration_request_logs', [
            'organization_id' => $organizationId,
            'integration_id' => $integrationId,
            'api_token_id' => $apiTokenId ?? $this->fixtures->apiToken($organizationId),
            'recipient' => $recipient,
            'status' => $status,
            'created_at' => sprintf('2026-01-01 10:00:%02d', $secondOffset),
        ]);
    }
}
