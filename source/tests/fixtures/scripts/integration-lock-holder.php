<?php

/**
 * Holds an integration row lock, for the concurrent activation and deletion tests.
 *
 * Usage: php integration-lock-holder.php <organization id> <integration id> <hold milliseconds>
 *        (activate <connection id> | link <api token id>)
 *
 * Connects with the test environment it inherits (`DB_*`), opens a transaction, locks the
 * integration as the action's real writer does (`activate`: `FOR UPDATE`; `link`, a token
 * creation: `FOR SHARE`) and prints `LOCKED` once the lock is held. It then holds the lock for
 * the given time, runs the action, commits and exits 0. Any failure is written on stderr and
 * exits 1.
 */

declare(strict_types=1);

use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\PdoFactory;
use Pidgey\Repository\ApiTokenRepository;
use Pidgey\Repository\IntegrationRepository;
use Pidgey\Repository\SmtpConnectionRepository;

require __DIR__ . '/../../../vendor/autoload.php';

if ($argc !== 6 || !in_array($argv[4], ['activate', 'link'], true)) {
    fwrite(STDERR, "usage: integration-lock-holder.php <organization> <integration> <ms> <action> <id>\n");

    exit(1);
}

[, $organizationId, $integrationId, $holdMilliseconds] = array_map(intval(...), array_slice($argv, 0, 4));
$action = $argv[4];
$targetId = (int) $argv[5];

try {
    $pdo = (new PdoFactory())->create(DatabaseConfig::fromEnv());
    $integrations = new IntegrationRepository($pdo);
    $pdo->beginTransaction();

    $locked = $action === 'activate'
        ? $integrations->lockForUpdate($organizationId, $integrationId) !== null
        : $integrations->lockIdsInOrganization($organizationId, [$integrationId]) !== [];

    if (!$locked) {
        throw new RuntimeException("no integration {$integrationId}");
    }

    fwrite(STDOUT, "LOCKED\n");
    fflush(STDOUT);
    usleep($holdMilliseconds * 1000);

    if ($action === 'activate') {
        (new SmtpConnectionRepository($pdo))->activate($integrationId, $targetId);
    } else {
        (new ApiTokenRepository($pdo))->linkIntegration($organizationId, $targetId, $integrationId);
    }

    $pdo->commit();
} catch (Throwable $exception) {
    fwrite(STDERR, 'integration-lock-holder: ' . $exception::class . ': ' . $exception->getMessage() . "\n");

    exit(1);
}

exit(0);
