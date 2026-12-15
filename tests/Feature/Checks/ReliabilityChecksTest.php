<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Reliability\CachePrefix;
use Jtargosz\Scorecard\Checks\Reliability\PendingMigrations;
use Jtargosz\Scorecard\Checks\Reliability\QueueRetryAfter;
use Jtargosz\Scorecard\Checks\Reliability\RouteActionsExist;
use Jtargosz\Scorecard\Checks\Reliability\SessionDriver;
use Jtargosz\Scorecard\Checks\Reliability\StorageLink;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Tests\Fixtures\InvokableController;
use Jtargosz\Scorecard\Tests\Fixtures\RouteController;
use Jtargosz\Scorecard\Tests\TestCase;

class ReliabilityChecksTest extends TestCase
{
    private const MIGRATIONS = __DIR__.'/../../Fixtures/migrations';

    public function test_session_driver(): void
    {
        $this->addWebRoute();

        config(['session.driver' => 'array']);
        $this->assertSame(Status::Skipped, $this->runCheck(new SessionDriver)->status);
        $this->assertSame(Status::Failed, $this->runCheck(new SessionDriver, Profile::Production)->status);

        config(['session.driver' => 'database']);
        $this->assertSame(Status::Passed, $this->runCheck(new SessionDriver, Profile::Production)->status);
    }

    public function test_route_actions(): void
    {
        $router = $this->app['router'];
        $router->get('/closure', fn () => 'ok');
        $router->get('/ok', [RouteController::class, 'index']);
        $router->get('/invokable', InvokableController::class);
        $router->get('/no-method', [RouteController::class, 'missing']);
        $router->post('/no-class', 'App\Http\Controllers\RemovedController@store');

        $result = $this->runCheck(new RouteActionsExist);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame([
            'GET /no-method points to '.RouteController::class.'::missing(), which does not exist.',
            'POST /no-class points to App\Http\Controllers\RemovedController, which does not exist.',
        ], array_map(fn ($issue) => $issue->message, $result->issues));
    }

    public function test_route_actions_pass_without_broken_routes(): void
    {
        $this->app['router']->get('/ok', [RouteController::class, 'index']);

        $this->assertSame(Status::Passed, $this->runCheck(new RouteActionsExist)->status);
    }

    public function test_storage_link(): void
    {
        $base = $this->temporaryDirectory();
        $link = $base.DIRECTORY_SEPARATOR.'public-storage';
        $target = $base.DIRECTORY_SEPARATOR.'app-public';
        $other = $base.DIRECTORY_SEPARATOR.'other';
        mkdir($target);
        mkdir($other);
        file_put_contents($target.DIRECTORY_SEPARATOR.'.gitignore', '*');
        config(['filesystems.links' => [$link => $target]]);

        $this->assertSame(Status::Passed, $this->runCheck(new StorageLink)->status, 'nothing to serve yet');

        file_put_contents($target.DIRECTORY_SEPARATOR.'avatar.png', '');
        $result = $this->runCheck(new StorageLink);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringEndsWith('public-storage does not exist.', $result->issues[0]->message);

        if (! @symlink($other, $link)) {
            $this->markTestSkipped('This system does not allow symlinks.');
        }

        $this->assertStringEndsWith('does not point to '.str_replace('\\', '/', $target).'.', $this->runCheck(new StorageLink)->issues[0]->message);

        // A broken link: Windows cannot link to a target that does not exist,
        // so the target is removed after the link is made.
        $this->removeLink($link);
        $gone = $base.DIRECTORY_SEPARATOR.'gone';
        mkdir($gone);
        symlink($gone, $link);
        rmdir($gone);
        $this->assertStringEndsWith('public-storage is broken.', $this->runCheck(new StorageLink)->issues[0]->message);

        $this->removeLink($link);
        symlink($target, $link);
        $result = $this->runCheck(new StorageLink);
        $this->assertSame(Status::Passed, $result->status, implode(' ', array_map(fn ($issue) => $issue->message, $result->issues)).' readlink: '.var_export(@readlink($link), true));
        $this->removeLink($link);
    }

    public function test_storage_link_is_skipped_without_links(): void
    {
        config(['filesystems.links' => []]);

        $this->assertSame(Status::Skipped, $this->runCheck(new StorageLink)->status);
    }

    public function test_cache_prefix(): void
    {
        config([
            'cache.default' => 'redis',
            'cache.stores.redis' => ['driver' => 'redis', 'connection' => 'cache'],
            'cache.prefix' => 'laravel_cache_',
            'database.redis.options.prefix' => 'laravel_database_',
        ]);

        $this->assertSame(Status::Skipped, $this->runCheck(new CachePrefix)->status);

        $result = $this->runCheck(new CachePrefix, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('The redis cache uses the default key prefix "laravel_cache_".', $result->issues[0]->message);

        config(['database.redis.options.prefix' => 'shop_database_']);
        $this->assertSame(Status::Passed, $this->runCheck(new CachePrefix, Profile::Production)->status, 'unique Redis prefix');

        config(['cache.default' => 'memcached', 'cache.stores.memcached' => ['driver' => 'memcached']]);
        $this->assertSame(Status::Failed, $this->runCheck(new CachePrefix, Profile::Production)->status);

        config(['cache.prefix' => 'shop_cache_']);
        $this->assertSame(Status::Passed, $this->runCheck(new CachePrefix, Profile::Production)->status);

        config(['cache.default' => 'file', 'cache.stores.file' => ['driver' => 'file']]);
        $this->assertSame(Status::Skipped, $this->runCheck(new CachePrefix, Profile::Production)->status);
    }

    public function test_cache_prefix_knows_the_laravel_12_defaults(): void
    {
        // Laravel 12+ derives Str::slug(APP_NAME).'-cache-' and '-database-'.
        config([
            'cache.default' => 'redis',
            'cache.stores.redis' => ['driver' => 'redis', 'connection' => 'cache'],
            'cache.prefix' => 'laravel-cache-',
            'database.redis.options.prefix' => 'laravel-database-',
        ]);

        $result = $this->runCheck(new CachePrefix, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('The redis cache uses the default key prefix "laravel-cache-".', $result->issues[0]->message);

        config(['cache.prefix' => 'shop-cache-']);
        $this->assertSame(Status::Passed, $this->runCheck(new CachePrefix, Profile::Production)->status);
    }

    public function test_queue_retry_after(): void
    {
        $this->assertSame(Status::Skipped, $this->runCheck(new QueueRetryAfter)->status, 'no Horizon');

        config([
            'queue.connections.redis.retry_after' => 90,
            'horizon' => [
                'defaults' => ['supervisor-1' => ['connection' => 'redis', 'timeout' => 60]],
                'environments' => [
                    'production' => ['supervisor-1' => ['maxProcesses' => 10], 'imports' => ['connection' => 'redis', 'timeout' => 120]],
                    'local' => ['supervisor-1' => []],
                ],
            ],
        ]);

        // The tests run in the "testing" environment, which has no supervisors.
        $this->assertSame(Status::Skipped, $this->runCheck(new QueueRetryAfter)->status);

        $result = $this->runCheck(new QueueRetryAfter, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertCount(1, $result->issues);
        $this->assertStringContainsString('"imports" has timeout 120', $result->issues[0]->message);
        $this->assertSame('queue.connections.redis.retry_after', $result->issues[0]->configKey);

        config(['queue.connections.redis.retry_after' => 150]);
        $this->assertSame(Status::Passed, $this->runCheck(new QueueRetryAfter, Profile::Production)->status);
    }

    public function test_pending_migrations(): void
    {
        $this->useSqliteInMemory();
        $this->app->make('migrator')->path(realpath(self::MIGRATIONS));

        $result = $this->runCheck(new PendingMigrations);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertContains('Migration 2026_01_01_000000_create_scorecard_widgets_table has not run.', $this->messages($result->issues));
        $this->assertContains('Migration 2026_01_02_000000_add_size_to_scorecard_widgets_table has not run.', $this->messages($result->issues));

        $this->artisan('migrate', ['--path' => realpath(self::MIGRATIONS), '--realpath' => true])->assertExitCode(0);

        $messages = $this->messages($this->runCheck(new PendingMigrations)->issues);
        $this->assertNotContains('Migration 2026_01_01_000000_create_scorecard_widgets_table has not run.', $messages);
        $this->assertNotContains('Migration 2026_01_02_000000_add_size_to_scorecard_widgets_table has not run.', $messages);
    }

    public function test_pending_migrations_without_a_database_is_skipped_without_details(): void
    {
        $missing = $this->temporaryDirectory().DIRECTORY_SEPARATOR.'no-such-database.sqlite';
        config([
            'database.default' => 'broken',
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => $missing, 'prefix' => ''],
        ]);
        $this->app->make('migrator')->path(realpath(self::MIGRATIONS));

        $result = $this->runCheck(new PendingMigrations);

        $this->assertSame(Status::Skipped, $result->status);
        $this->assertStringStartsWith('Could not connect to the database', (string) $result->reason);
        $this->assertStringNotContainsString('no-such-database', (string) $result->reason);
    }

    private function useSqliteInMemory(): void
    {
        config([
            'database.default' => 'scorecard',
            'database.connections.scorecard' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
    }

    /**
     * @param  list<Issue>  $issues
     * @return list<string>
     */
    private function messages(array $issues): array
    {
        return array_map(fn ($issue) => $issue->message, $issues);
    }

    private function removeLink(string $link): void
    {
        // Windows removes directory links with rmdir().
        @unlink($link) || @rmdir($link);
    }
}
