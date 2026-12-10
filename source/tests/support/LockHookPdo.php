<?php

declare(strict_types=1);

namespace Pidgey\Tests\Support;

use Closure;
use PDO;
use PDOStatement;

/**
 * A PDO that runs a hook once, right before the first locking read (`FOR UPDATE` or `FOR SHARE`)
 * is prepared, so a test can change a row deterministically between a listing and the lock,
 * while no lock is held yet.
 */
final class LockHookPdo extends PDO
{
    private ?Closure $beforeLock = null;

    /**
     * Sets the hook run once before the next locking statement is prepared.
     *
     * @param Closure $hook Closure(): void.
     */
    public function beforeNextLock(Closure $hook): void
    {
        $this->beforeLock = $hook;
    }

    /**
     * Runs the pending hook when the statement locks, then prepares it.
     *
     * @param string            $query   The statement.
     * @param array<int, mixed> $options Driver options.
     */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->beforeLock !== null && preg_match('/FOR (UPDATE|SHARE)/', $query) === 1) {
            $hook = $this->beforeLock;
            $this->beforeLock = null;
            $hook();
        }

        return parent::prepare($query, $options);
    }
}
