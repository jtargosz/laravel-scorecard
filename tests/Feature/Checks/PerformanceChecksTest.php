<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\Performance\AutoloaderOptimized;
use Jtargosz\Scorecard\Checks\Performance\CacheDriver;
use Jtargosz\Scorecard\Checks\Performance\EventsCached;
use Jtargosz\Scorecard\Checks\Performance\LogLevel;
use Jtargosz\Scorecard\Checks\Performance\NoDevDependencies;
use Jtargosz\Scorecard\Checks\Performance\RoutesCached;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Compat\ComposerInfo;
use Jtargosz\Scorecard\Compat\EventDiscovery;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Tests\TestCase;

class PerformanceChecksTest extends TestCase
{
    public function test_all_are_production_only(): void
    {
        foreach ([new RoutesCached, new EventsCached, new AutoloaderOptimized, new NoDevDependencies, new CacheDriver, new LogLevel] as $check) {
            $this->assertSame(Status::Skipped, $this->runCheck($check)->status, $check->id());
        }
    }

    public function test_routes_cached(): void
    {
        $this->assertCacheFileCheck(new RoutesCached, $this->app->getCachedRoutesPath(), 'Routes are not cached.');
    }

    public function test_events_cached(): void
    {
        $this->app->instance(EventDiscovery::class, new EventDiscovery(true));

        $this->assertCacheFileCheck(new EventsCached, $this->app->getCachedEventsPath(), 'Events are not cached.');
    }

    public function test_events_cached_is_skipped_without_event_discovery(): void
    {
        // Laravel 9 and 10 skeletons turn discovery off: the event cache holds nothing to save.
        $this->app->instance(EventDiscovery::class, new EventDiscovery(false));

        $result = $this->runCheck(new EventsCached, Profile::Production);

        $this->assertSame(Status::Skipped, $result->status);
        $this->assertSame(EventsCached::DISCOVERY_OFF, $result->reason);
    }

    public function test_autoloader_optimized(): void
    {
        $dir = $this->temporaryDirectory();
        file_put_contents($dir.'/composer.json', json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/', 'Database\\Seeders\\' => 'database/seeders/']]]));

        file_put_contents($dir.'/plain.php', "<?php return ['Composer\\\\InstalledVersions' => '/vendor/composer/InstalledVersions.php'];");
        $this->useComposer(new ComposerInfo(false, $dir.'/plain.php', $dir.'/composer.json'));

        $result = $this->runCheck(new AutoloaderOptimized, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('The Composer classmap has no classes from App\\, Database\\Seeders\\.', $result->issues[0]->message);

        file_put_contents($dir.'/optimized.php', "<?php return ['App\\\\Models\\\\User' => '/app/Models/User.php'];");
        $this->useComposer(new ComposerInfo(false, $dir.'/optimized.php', $dir.'/composer.json'));
        $this->assertSame(Status::Passed, $this->runCheck(new AutoloaderOptimized, Profile::Production)->status);
    }

    public function test_autoloader_is_skipped_without_namespaces_or_classmap(): void
    {
        $dir = $this->temporaryDirectory();
        file_put_contents($dir.'/composer.json', '{"autoload": {"classmap": ["database"]}}');

        $this->useComposer(new ComposerInfo(false, null, $dir.'/composer.json'));
        $this->assertSame(Status::Skipped, $this->runCheck(new AutoloaderOptimized, Profile::Production)->status);

        file_put_contents($dir.'/composer.json', '{"autoload": {"psr-4": {"App\\\\": "app/"}}}');
        $this->useComposer(new ComposerInfo(false, null, $dir.'/composer.json'));
        $this->assertSame(Status::Skipped, $this->runCheck(new AutoloaderOptimized, Profile::Production)->status);
    }

    public function test_no_dev_dependencies(): void
    {
        $this->useComposer(new ComposerInfo(true, null, null));
        $this->assertSame(Status::Failed, $this->runCheck(new NoDevDependencies, Profile::Production)->status);

        $this->useComposer(new ComposerInfo(false, null, null));
        $this->assertSame(Status::Passed, $this->runCheck(new NoDevDependencies, Profile::Production)->status);

        $this->useComposer(new ComposerInfo(null, null, null));
        $this->assertSame(Status::Skipped, $this->runCheck(new NoDevDependencies, Profile::Production)->status);
    }

    public function test_cache_driver(): void
    {
        config(['cache.default' => 'file', 'cache.stores.file.driver' => 'file']);
        $this->assertSame(Status::Passed, $this->runCheck(new CacheDriver, Profile::Production)->status);

        config(['cache.default' => 'array', 'cache.stores.array.driver' => 'array']);
        $result = $this->runCheck(new CacheDriver, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('cache.default', $result->issues[0]->configKey);

        config(['cache.default' => 'missing']);
        $this->assertSame(Status::Skipped, $this->runCheck(new CacheDriver, Profile::Production)->status);
    }

    public function test_log_level_follows_stacks(): void
    {
        config([
            'logging.default' => 'stack',
            'logging.channels.stack' => ['driver' => 'stack', 'channels' => ['single', 'slack', 'nowhere', 'loop']],
            'logging.channels.single' => ['driver' => 'single', 'level' => 'debug'],
            'logging.channels.slack' => ['driver' => 'slack', 'level' => 'critical'],
            'logging.channels.nowhere' => ['driver' => 'null'],
            'logging.channels.loop' => ['driver' => 'stack', 'channels' => ['loop', 'single']],
        ]);

        $result = $this->runCheck(new LogLevel, Profile::Production);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertCount(1, $result->issues);
        $this->assertSame('logging.channels.single.level', $result->issues[0]->configKey);

        config(['logging.channels.single.level' => 'warning']);
        $this->assertSame(Status::Passed, $this->runCheck(new LogLevel, Profile::Production)->status);
    }

    public function test_a_channel_without_a_level_logs_at_debug(): void
    {
        config(['logging.default' => 'daily', 'logging.channels.daily' => ['driver' => 'daily']]);

        $this->assertSame(Status::Failed, $this->runCheck(new LogLevel, Profile::Production)->status);
    }

    private function assertCacheFileCheck(Check $check, string $cacheFile, string $message): void
    {
        $this->assertFileDoesNotExist($cacheFile);

        $result = $this->runCheck($check, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame($message, $result->issues[0]->message);

        // The app is booted, so a placeholder file only affects the check.
        file_put_contents($cacheFile, '<?php return [];');

        try {
            $this->assertSame(Status::Passed, $this->runCheck($check, Profile::Production)->status);
        } finally {
            @unlink($cacheFile);
        }
    }

    private function useComposer(ComposerInfo $composer): void
    {
        $this->app->instance(ComposerInfo::class, $composer);
    }
}
