<?php

/**
 * Creates an organization's default integration and holds the transaction open, for the
 * concurrent get-or-create test.
 *
 * Usage: php default-integration-holder.php <organization id> <hold milliseconds>
 *
 * Connects with the test environment it inherits (`DB_*`), opens a transaction, runs
 * `findOrCreateDefault()` and prints `LOCKED` once the row is inserted but not committed. It then
 * holds for the given time, commits and exits 0. Any failure is written on stderr and exits 1.
 */

declare(strict_types=1);

use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\PdoFactory;
use Pidgey\Repository\IntegrationRepository;

require __DIR__ . '/../../../vendor/autoload.php';

if ($argc !== 3 || !ctype_digit($argv[1]) || !ctype_digit($argv[2])) {
    fwrite(STDERR, "usage: default-integration-holder.php <organization id> <hold ms>\n");

    exit(1);
}

try {
    $pdo = (new PdoFactory())->create(DatabaseConfig::fromEnv());
    $pdo->beginTransaction();
    (new IntegrationRepository($pdo))->findOrCreateDefault((int) $argv[1]);

    fwrite(STDOUT, "LOCKED\n");
    fflush(STDOUT);
    usleep((int) $argv[2] * 1000);

    $pdo->commit();
} catch (Throwable $exception) {
    fwrite(STDERR, 'default-integration-holder: ' . $exception::class . ': ' . $exception->getMessage() . "\n");

    exit(1);
}

exit(0);
