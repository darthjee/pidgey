<?php

/**
 * Deletes an integration and holds the transaction open, for the test of a token creation racing
 * a deletion.
 *
 * Usage: php integration-delete-holder.php <integration id> <hold milliseconds>
 *
 * Connects with the test environment it inherits (`DB_*`), opens a transaction, locks the row
 * `FOR UPDATE` (as a deletion does), deletes it and prints `LOCKED` before committing. It then
 * holds for the given time, commits and exits 0. Any failure is written on stderr and exits 1.
 */

declare(strict_types=1);

use Pidgey\Infra\DatabaseConfig;
use Pidgey\Infra\PdoFactory;

require __DIR__ . '/../../../vendor/autoload.php';

if ($argc !== 3 || !ctype_digit($argv[1]) || !ctype_digit($argv[2])) {
    fwrite(STDERR, "usage: integration-delete-holder.php <integration id> <hold ms>\n");

    exit(1);
}

try {
    $pdo = (new PdoFactory())->create(DatabaseConfig::fromEnv());
    $pdo->beginTransaction();

    foreach (['SELECT id FROM integrations WHERE id = ? FOR UPDATE', 'DELETE FROM integrations WHERE id = ?'] as $sql) {
        $pdo->prepare($sql)->execute([(int) $argv[1]]);
    }

    fwrite(STDOUT, "LOCKED\n");
    fflush(STDOUT);
    usleep((int) $argv[2] * 1000);

    $pdo->commit();
} catch (Throwable $exception) {
    fwrite(STDERR, 'integration-delete-holder: ' . $exception::class . ': ' . $exception->getMessage() . "\n");

    exit(1);
}

exit(0);
