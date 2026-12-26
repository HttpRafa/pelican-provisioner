<?php

declare(strict_types=1);

namespace PelicanProvisioner\Services;

use App\Models\Server;
use Closure;
use Illuminate\Database\Connection;

/**
 * One lock for all users around picking a node and a port. The user lock does not stop two users from picking the same free port or the same last room on a node, and the servers table has no unique port.
 *
 * It is always taken after the user lock. A create gives it back as soon as the server row is saved, before the node is called, so a slow node does not hold up everyone else. Webhooks for a new server are sent before that when the queue runs synchronously, so a slow one does.
 *
 * The panel keeps rows locked while it calls a node or a database host, for example for a backup or a new node token. A statement under this lock that needs such a row would keep everyone else waiting too, so it gives up after a short wait. SQLite has no row locks.
 */
final class PlacementLock
{
    private const string NAME = 'pp_placement';

    private const int ROW_WAIT_SECONDS = 1;

    /** @var (Closure(): void)|null */
    private ?Closure $release = null;

    /** The server that the running create has saved. Its cleanup needs the id, because the panel's creation service throws without naming the server. */
    public ?int $savedServerId = null;

    /** The new server, as long as the node may have it. */
    public ?Server $serverOnNode = null;

    public function __construct(
        private readonly NamedLock $lock,
        private readonly Connection $connection,
    ) {}

    public function run(callable $callback): mixed
    {
        $this->savedServerId = null;
        $this->serverOnNode = null;
        $release = $this->lock->acquire(self::NAME);
        $this->release = $release;

        try {
            $restoreRowWait = $this->shortenRowWait();
            $this->release = static function () use ($restoreRowWait, $release): void {
                $restoreRowWait();
                $release();
            };

            return $callback();
        } finally {
            $this->release();
        }
    }

    /** Does nothing when the lock is not held. */
    public function release(): void
    {
        $release = $this->release;
        $this->release = null;

        if ($release !== null) {
            $release();
        }
    }

    /** @return Closure(): void Restores the wait, because a long-lived worker keeps its connection. */
    private function shortenRowWait(): Closure
    {
        [$read, $write, $short] = match ($this->connection->getDriverName()) {
            'mysql', 'mariadb' => ['SELECT @@SESSION.innodb_lock_wait_timeout', 'SET SESSION innodb_lock_wait_timeout = ?', self::ROW_WAIT_SECONDS],
            'pgsql' => ["SELECT current_setting('lock_timeout')", "SELECT set_config('lock_timeout', ?, false)", self::ROW_WAIT_SECONDS.'s'],
            default => [null, null, null],
        };

        if ($read === null) {
            return static function (): void {};
        }

        $before = $this->connection->scalar($read);
        $this->connection->statement($write, [$short]);

        // This only fails when the connection is lost, or on PostgreSQL in a failed transaction, whose rollback restores the wait as well.
        return function () use ($write, $before): void {
            rescue(fn () => $this->connection->statement($write, [$before]), report: false);
        };
    }
}
