<?php

namespace Jtargosz\Scorecard\Engine;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Throwable;

/**
 * Connects to the default database once per run, so checks that need it can
 * be skipped together. Laravel retries a connection that fails with a "lost
 * connection" error, and a host that does not resolve counts as one. On a
 * machine without the database host every query then waits for the DNS
 * timeout several times, so the host is resolved first.
 */
final class DatabaseProbe
{
    public const UNRESOLVED_HOST = 'The database host does not resolve to an IPv4 address.';

    public function __construct(private readonly Application $app) {}

    /**
     * Null when the default connection works, otherwise a reason that is safe
     * to show: driver messages can contain hosts and user names, so only the
     * exception class is shown.
     */
    public function problem(): ?string
    {
        try {
            $connection = $this->app->make('db')->connection();
        } catch (Throwable $e) {
            return self::couldNotConnect($e);
        }

        if (! $connection instanceof Connection) {
            return null;
        }

        if ($connection->getDriverName() !== 'sqlite' && ! $this->resolves($connection->getConfig('host'))) {
            return self::UNRESOLVED_HOST;
        }

        try {
            $connection->getPdo();
        } catch (Throwable $e) {
            return self::couldNotConnect($e);
        }

        return null;
    }

    public static function couldNotConnect(Throwable $e): string
    {
        return sprintf('Could not connect to the database (%s).', get_class($e));
    }

    /**
     * True when at least one host resolves, or when the hosts are not names
     * this probe can check (IP addresses, localhost, sockets, no host at all).
     */
    private function resolves(mixed $hosts): bool
    {
        $names = [];

        foreach ((array) $hosts as $host) {
            if (! is_string($host) || $host === '' || strcasecmp($host, 'localhost') === 0) {
                return true;
            }

            $host = trim($host, '[]');

            if (filter_var($host, FILTER_VALIDATE_IP) !== false || str_starts_with($host, '/')) {
                return true;
            }

            // Only plain DNS names are looked up. SQL Server instances
            // (db\SQLEXPRESS), tcp: prefixes and PostgreSQL host lists
            // (db1,db2) go to the driver, which understands them.
            if (preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?\.?$/', $host) !== 1) {
                return true;
            }

            $names[] = $host;
        }

        foreach ($names as $name) {
            // Only IPv4 lookups are portable. A host with only an AAAA record
            // is skipped with the reason instead of giving a wrong result.
            if (gethostbynamel($name) !== false) {
                return true;
            }
        }

        return $names === [];
    }
}
