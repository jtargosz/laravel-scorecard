<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\DatabaseProbe;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use Jtargosz\Scorecard\Tests\TestCase;
use ReflectionMethod;
use RuntimeException;

class DatabaseProbeTest extends TestCase
{
    public function test_a_working_connection_has_no_problem(): void
    {
        $this->useConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);

        $this->assertNull((new DatabaseProbe($this->app))->problem());
    }

    public function test_a_host_that_does_not_resolve_is_not_connected_to(): void
    {
        // .invalid never resolves (RFC 6761). No PDO extension is needed,
        // because the probe stops before connecting.
        $this->useConnection(['driver' => 'mysql', 'host' => 'scorecard-db.invalid', 'database' => 'app', 'username' => 'secret-user', 'password' => '']);

        $this->assertSame(DatabaseProbe::UNRESOLVED_HOST, (new DatabaseProbe($this->app))->problem());
    }

    public function test_a_failed_connection_shows_only_the_exception_class(): void
    {
        $missing = $this->temporaryDirectory().DIRECTORY_SEPARATOR.'no-such-database.sqlite';
        $this->useConnection(['driver' => 'sqlite', 'database' => $missing, 'prefix' => '']);

        $problem = (string) (new DatabaseProbe($this->app))->problem();

        $this->assertStringStartsWith('Could not connect to the database (', $problem);
        $this->assertStringNotContainsString('no-such-database', $problem);
    }

    public function test_ip_addresses_and_localhost_are_not_resolved(): void
    {
        $probe = new DatabaseProbe($this->app);
        $resolves = new ReflectionMethod($probe, 'resolves');

        foreach (['127.0.0.1', '::1', '[::1]', 'localhost', '/var/run/mysqld/mysqld.sock', '', null] as $host) {
            $this->assertTrue($resolves->invoke($probe, $host), var_export($host, true));
        }

        // Not DNS names, so the driver decides: a SQL Server instance, a
        // tcp: prefix and a PostgreSQL host list.
        foreach (['dbserver.invalid\SQLEXPRESS', 'tcp:dbserver.invalid', 'db1.invalid,db2.invalid'] as $host) {
            $this->assertTrue($resolves->invoke($probe, $host), $host);
        }

        $this->assertTrue($resolves->invoke($probe, ['scorecard-db.invalid', '10.0.0.5']));
        $this->assertFalse($resolves->invoke($probe, ['scorecard-db.invalid', 'scorecard-replica.invalid']));
    }

    public function test_database_checks_are_skipped_once_the_probe_fails(): void
    {
        $this->useConnection(['driver' => 'mysql', 'host' => 'scorecard-db.invalid', 'database' => 'app', 'username' => 'app', 'password' => '']);

        $runs = (new Runner)->run([
            new FakeCheck('db-one', database: true, throws: new RuntimeException('should not query')),
            new FakeCheck('db-two', database: true, throws: new RuntimeException('should not query')),
            new FakeCheck('no-db'),
        ], $this->context());

        $this->assertSame(Status::Skipped, $runs[0]->result->status);
        $this->assertSame(DatabaseProbe::UNRESOLVED_HOST, $runs[0]->result->reason);
        $this->assertSame(Status::Skipped, $runs[1]->result->status);
        $this->assertSame(Status::Passed, $runs[2]->result->status);
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function useConnection(array $connection): void
    {
        config(['database.default' => 'probe', 'database.connections.probe' => $connection]);
    }
}
