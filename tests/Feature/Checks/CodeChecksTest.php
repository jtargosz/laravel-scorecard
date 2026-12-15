<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Performance\LazyLoadingPrevention;
use Jtargosz\Scorecard\Checks\Performance\QueueDriver;
use Jtargosz\Scorecard\Checks\Reliability\DebugCallsLeft;
use Jtargosz\Scorecard\Checks\Reliability\EnvCallOutsideConfig;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Tests\TestCase;

class CodeChecksTest extends TestCase
{
    private const APP = __DIR__.'/../../Fixtures/app';

    private ?Context $lastContext = null;

    public function test_the_index_lists_php_files_and_blade_templates_and_notes_parse_errors(): void
    {
        $this->scan(['app', 'config', 'resources/views']);
        $context = $this->context();
        $code = $context->code();

        $this->assertSame(
            ['app/Broken.php', 'app/Http/Controllers/UserController.php', 'app/Jobs/SendReport.php', 'app/Support/Helpers.php', 'config/services.php'],
            array_map(fn ($file) => $file->path, $code->phpFiles())
        );
        $this->assertSame(['resources/views/home.blade.php'], array_map(fn ($file) => $file->path, $code->bladeFiles()));
        $this->assertCount(1, $context->notes());
        // The parser reports the line of the unexpected "}", with php-parser 4 and 5 alike.
        $this->assertStringStartsWith('app/Broken.php:8 could not be parsed', $context->notes()[0]);
    }

    public function test_excluded_directories_are_skipped(): void
    {
        $this->scan(['app'], ['app/Http']);

        $this->assertNotContains(
            'app/Http/Controllers/UserController.php',
            array_map(fn ($file) => $file->path, $this->context()->code()->phpFiles())
        );
    }

    public function test_env_calls_outside_config(): void
    {
        $this->scan(['app', 'config']);

        $result = $this->runIn(new EnvCallOutsideConfig);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(
            ['app/Http/Controllers/UserController.php:15', 'app/Support/Helpers.php:14'],
            array_map(fn ($issue) => $issue->location(), $result->issues)
        );
        $this->assertSame("\$key = env('SERVICE_KEY');", $result->issues[0]->snippet);
    }

    public function test_env_in_a_moved_config_directory_is_fine(): void
    {
        // Real-app regression: BookStack keeps its config in app/Config.
        if (! method_exists($this->app, 'useConfigPath')) {
            $this->markTestSkipped('useConfigPath() exists on Laravel 10+.');
        }

        $root = $this->temporaryDirectory();
        mkdir($root.'/app/Config', 0775, true);
        mkdir($root.'/app/Http', 0775, true);
        file_put_contents($root.'/app/Config/api.php', "<?php\n\nreturn ['count' => env('API_COUNT', 100)];\n");
        file_put_contents($root.'/app/Http/Kernel.php', "<?php\n\n\$x = env('API_COUNT');\n");

        $this->app->instance(CodeIndex::class, new CodeIndex($root, ['app']));
        $original = $this->app->configPath();
        $this->app->useConfigPath($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Config');

        try {
            $result = $this->runIn(new EnvCallOutsideConfig);
        } finally {
            $this->app->useConfigPath($original);
        }

        $this->assertSame(['app/Http/Kernel.php:3'], array_map(fn ($issue) => $issue->location(), $result->issues));
    }

    public function test_env_in_config_files_is_fine(): void
    {
        $this->scan(['config']);

        $this->assertSame(Status::Passed, $this->runIn(new EnvCallOutsideConfig)->status);
    }

    public function test_debug_calls_in_php_and_blade(): void
    {
        $this->scan(['app', 'resources/views']);

        $result = $this->runIn(new DebugCallsLeft);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame([
            'app/Http/Controllers/UserController.php:11 dd() is left in the code.',
            'app/Http/Controllers/UserController.php:13 ->dump() is left in the code.',
            'app/Http/Controllers/UserController.php:20 var_dump() is left in the code.',
            'resources/views/home.blade.php:2 @dump is left in the template.',
            'resources/views/home.blade.php:4 dd() is left in the template.',
            // Blade prints @{{ }} and verbatim blocks as text, and lines below a block keep their numbers.
            'resources/views/home.blade.php:13 dump() is left in the template.',
        ], array_map(fn ($issue) => $issue->location().' '.$issue->message, $result->issues));

        $this->assertSame(
            [
                'app/Http/Controllers/UserController.php:17 kept for the support team demo',
                'resources/views/home.blade.php:7 shown only to admins',
            ],
            array_map(fn ($suppressed) => $suppressed->issue->location().' '.$suppressed->reason, $result->suppressed)
        );

        $this->assertContains(
            'app/Http/Controllers/UserController.php:19: scorecard-ignore debug-calls-left has no reason, so it does not silence anything. Add one after a colon.',
            $this->lastContext?->notes() ?? []
        );
    }

    public function test_a_check_with_only_silenced_issues_passes(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/app');
        file_put_contents($root.'/app/Demo.php', "<?php\n\ndd(1); // scorecard-ignore debug-calls-left: demo page\n");
        $this->app->instance(CodeIndex::class, new CodeIndex($root, ['app']));

        $result = $this->runIn(new DebugCallsLeft);

        $this->assertSame(Status::Passed, $result->status);
        $this->assertCount(1, $result->suppressed);
    }

    public function test_windows_line_endings_keep_line_numbers(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/app');
        file_put_contents($root.'/app/Crlf.php', "<?php\r\n\r\nnamespace App;\r\n\r\ndump(1);\r\n");
        $this->app->instance(CodeIndex::class, new CodeIndex($root, ['app']));

        $result = $this->runIn(new DebugCallsLeft);

        $this->assertSame('app/Crlf.php:5', $result->issues[0]->location());
        $this->assertSame('dump(1);', $result->issues[0]->snippet);
    }

    public function test_queue_driver_fails_only_with_queued_classes_on_sync(): void
    {
        $this->scan(['app']);
        config(['queue.default' => 'sync', 'queue.connections.sync.driver' => 'sync']);

        $this->assertSame(Status::Skipped, $this->runIn(new QueueDriver)->status);

        $result = $this->runIn(new QueueDriver, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringContainsString('1 queued class run inside the web request, for example App\Jobs\SendReport.', $result->issues[0]->message);
        $this->assertSame('queue.default', $result->issues[0]->configKey);

        config(['queue.default' => 'database', 'queue.connections.database.driver' => 'database']);
        $this->assertSame(Status::Passed, $this->runIn(new QueueDriver, Profile::Production)->status);

        $this->scan(['config']);
        config(['queue.default' => 'sync']);
        $this->assertSame(Status::Passed, $this->runIn(new QueueDriver, Profile::Production)->status, 'nothing is queued');
    }

    public function test_lazy_loading_prevention_is_a_suggestion(): void
    {
        $this->scan(['app']);
        $result = $this->runIn(new LazyLoadingPrevention);
        $this->assertSame(Status::Failed, $result->status);

        $this->scan(['app', 'app-strict']);
        $this->assertSame(Status::Passed, $this->runIn(new LazyLoadingPrevention)->status);
    }

    /**
     * @param  list<string>  $paths
     * @param  list<string>  $exclude
     */
    private function scan(array $paths, array $exclude = []): void
    {
        $this->app->instance(CodeIndex::class, new CodeIndex((string) realpath(self::APP), $paths, $exclude));
    }

    private function runIn(Check $check, Profile $profile = Profile::Development): CheckResult
    {
        $this->lastContext = $this->context($profile);

        return (new Runner)->run([$check], $this->lastContext)[0]->result;
    }
}
