<?php

/**
 * Organization-area routes (SMTP connections, integrations and API tokens; the organization
 * routes join later), required from config/routes.php.
 *
 * Every route is gated by the Gate middleware (cookie access token of an approved user), with
 * no admin check. The global OriginCheck rejects cross-site POSTs, PATCHes and DELETEs before
 * the gate (see api/endpoints/pidgey-admin.md#guards).
 */

declare(strict_types=1);

use Pidgey\Auth\Gate;
use Pidgey\Http\Handler\ApiTokenHandler;
use Pidgey\Http\Handler\ApiTokensHandler;
use Pidgey\Http\Handler\IntegrationDisableHandler;
use Pidgey\Http\Handler\IntegrationEnableHandler;
use Pidgey\Http\Handler\IntegrationHandler;
use Pidgey\Http\Handler\IntegrationRequestLogsHandler;
use Pidgey\Http\Handler\IntegrationsHandler;
use Pidgey\Http\Handler\SmtpConnectionActivateHandler;
use Pidgey\Http\Handler\SmtpConnectionDeactivateHandler;
use Pidgey\Http\Handler\SmtpConnectionHandler;
use Pidgey\Http\Handler\SmtpConnectionTestHandler;
use Pidgey\Http\Handler\SmtpConnectionsHandler;
use Pidgey\Http\Router;

/** @var Router $router */
$router->get('/smtp-connections/:id.json', SmtpConnectionHandler::class, [Gate::class]);
$router->patch('/smtp-connections/:id.json', SmtpConnectionHandler::class, [Gate::class]);
$router->delete('/smtp-connections/:id.json', SmtpConnectionHandler::class, [Gate::class]);
$router->post('/smtp-connections/:id/activate.json', SmtpConnectionActivateHandler::class, [Gate::class]);
$router->post('/smtp-connections/:id/deactivate.json', SmtpConnectionDeactivateHandler::class, [Gate::class]);
$router->post('/smtp-connections/:id/test.json', SmtpConnectionTestHandler::class, [Gate::class]);
$router->get('/integrations.json', IntegrationsHandler::class, [Gate::class]);
$router->post('/integrations.json', IntegrationsHandler::class, [Gate::class]);
$router->get('/integrations/:id.json', IntegrationHandler::class, [Gate::class]);
$router->patch('/integrations/:id.json', IntegrationHandler::class, [Gate::class]);
$router->delete('/integrations/:id.json', IntegrationHandler::class, [Gate::class]);
$router->post('/integrations/:id/enable.json', IntegrationEnableHandler::class, [Gate::class]);
$router->post('/integrations/:id/disable.json', IntegrationDisableHandler::class, [Gate::class]);
$router->get('/integrations/:integrationId/smtp-connections.json', SmtpConnectionsHandler::class, [Gate::class]);
$router->post('/integrations/:integrationId/smtp-connections.json', SmtpConnectionsHandler::class, [Gate::class]);
$router->get('/api-tokens.json', ApiTokensHandler::class, [Gate::class]);
$router->post('/api-tokens.json', ApiTokensHandler::class, [Gate::class]);
$router->delete('/api-tokens/:id.json', ApiTokenHandler::class, [Gate::class]);
$router->post('/integration-request-logs/search.json', IntegrationRequestLogsHandler::class, [Gate::class]);
