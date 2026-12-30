<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Compat\ComposerInfo;
use Jtargosz\Scorecard\Dependencies\Advisory;
use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;
use Jtargosz\Scorecard\Dependencies\ProcessComposerAudit;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\Invocation;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\ReportBuilder;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Report\AgentRenderer;
use Jtargosz\Scorecard\Report\JsonRenderer;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Tests\Fixtures\FakeComposerAudit;
use Jtargosz\Scorecard\Tests\Fixtures\ReportSchema;
use Jtargosz\Scorecard\Tests\TestCase;

/**
 * Scoring the code of a package, not a running app.
 */
class PackageProfileTest extends TestCase
{
    private string $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->package = $this->temporaryDirectory();
        $this->app->instance(ComposerAudit::class, new FakeComposerAudit(AuditResult::of([])));
        $this->writePackage($this->package);
    }

    public function test_only_the_code_of_the_package_is_scored(): void
    {
        $report = $this->build();

        $this->assertSame(Profile::Package, $report->profile);
        $this->assertSame([], $report->withStatus(Status::Error), 'no check crashes in package mode');

        $failed = [];
        foreach ($report->withStatus(Status::Failed) as $run) {
            foreach ($run->result->issues as $issue) {
                $failed[$run->check->id()][] = $issue->file;
            }
        }

        // The code under src/ is judged; config/ may call env(), tests/ and vendor/ are not scanned.
        $this->assertSame(['debug-calls-left', 'env-call-outside-config', 'sql-injection-raw'], array_keys($failed) === [] ? [] : $this->sorted(array_keys($failed)));
        $this->assertSame(['src/WidgetController.php'], array_values(array_unique(array_merge(...array_values($failed)))));
    }

    public function test_checks_of_a_running_app_are_skipped_and_leave_a_category_without_a_score(): void
    {
        $report = $this->build();

        foreach (['app-key-set', 'debug-mode-off', 'config-cached', 'framework-eol', 'php-eol', 'route-actions-exist', 'storage-link'] as $id) {
            $run = $this->checkRun($report, $id);
            $this->assertSame(Status::Skipped, $run->result->status, $id);
            $this->assertSame(Runner::NOT_FOR_PACKAGES, $run->result->reason, $id);
        }

        $this->assertNull($report->scores->category(Category::Performance));
        $this->assertNotNull($report->scores->category(Category::Security));
        $this->assertLessThan(100, $report->scores->category(Category::Security));
        $this->assertLessThan(100, $report->scores->category(Category::Reliability));
        $this->assertContains(
            'Package mode: scored the code of acme/widgets. Checks that need a running app are not run, so a category can be n/a.',
            $report->notes
        );
    }

    public function test_a_config_directory_inside_src_may_call_env_in_a_package(): void
    {
        file_put_contents($this->package.'/src/WidgetController.php', "<?php\n\nnamespace Acme\\Widgets;\n\nclass WidgetController\n{\n}\n");
        mkdir($this->package.'/src/config', 0775, true);
        file_put_contents($this->package.'/src/config/widgets.php', "<?php\n\nreturn ['key' => env('WIDGET_KEY')];\n");
        file_put_contents($this->package.'/src/Settings.php', "<?php\n\nnamespace Acme\\Widgets;\n\nclass Settings\n{\n    public function key()\n    {\n        return env('WIDGET_KEY');\n    }\n}\n");

        $files = [];
        foreach ($this->build()->withStatus(Status::Failed) as $run) {
            foreach ($run->result->issues as $issue) {
                $files[] = $issue->file;
            }
        }

        $this->assertSame(['src/Settings.php'], $files);
    }

    public function test_a_file_autoloaded_from_the_package_root_is_scanned(): void
    {
        file_put_contents($this->package.'/helpers.php', "<?php\n\nfunction widget(\$value)\n{\n    dd(\$value);\n}\n");
        file_put_contents($this->package.'/composer.json', json_encode([
            'name' => 'acme/widgets',
            'autoload' => ['files' => ['helpers.php']],
        ]));

        $files = array_column($this->checkRun($this->build(), 'debug-calls-left')->result->issues, 'file');

        $this->assertSame(['helpers.php'], $files);
    }

    public function test_a_package_without_php_files_gets_no_score_and_no_badge(): void
    {
        unlink($this->package.'/src/WidgetController.php');
        unlink($this->package.'/config/widgets.php');
        $badge = $this->temporaryDirectory().'/badge.json';

        $this->assertSame(2, Artisan::call('scorecard', ['--package' => true, '--root' => $this->package, '--offline' => true, '--badge-json' => $badge]));
        $this->assertStringContainsString('There are no PHP files to score', Artisan::output());
        $this->assertFileDoesNotExist($badge);
    }

    public function test_a_clean_package_scores_100(): void
    {
        file_put_contents($this->package.'/src/WidgetController.php', "<?php\n\nnamespace Acme\\Widgets;\n\nclass WidgetController\n{\n}\n");

        $report = $this->build();

        $this->assertSame([], $report->withStatus(Status::Failed));
        $this->assertSame([], $report->withStatus(Status::Error));
        $this->assertSame(100, $report->scores->overall);
    }

    public function test_only_advisories_of_required_packages_count_for_a_package(): void
    {
        file_put_contents($this->package.'/composer.json', json_encode([
            'name' => 'acme/widgets',
            'autoload' => ['psr-4' => ['Acme\\Widgets\\' => 'src/']],
            'require' => ['php' => '^8.1', 'Acme/Lib' => '^1.2', 'ext-json' => '*'],
            'require-dev' => ['acme/dev-tool' => '^1.0'],
        ]));
        $this->app->instance(ComposerAudit::class, new FakeComposerAudit(AuditResult::of([
            new Advisory('acme/lib', 'XSS in the renderer', 'CVE-2026-2', null, 'high'),
            new Advisory('symfony/http-foundation', 'Signed URIs', 'CVE-2026-3', null, 'high'),
            new Advisory('acme/dev-tool', 'In a dev tool', null, null, 'critical'),
        ])));

        $run = $this->checkRun($this->build(offline: false), 'vulnerable-dependencies');

        $this->assertSame(Status::Failed, $run->result->status);
        $this->assertCount(1, $run->result->issues, 'not what the framework pulls in, nor a dev package');
        $this->assertStringStartsWith('acme/lib', $run->result->issues[0]->message);
        $this->assertStringContainsString('installed under your constraint "^1.2", has 1 security advisory, the most severe high', $run->result->issues[0]->message);
        $this->assertSame('composer.json', $run->result->issues[0]->file);

        // An app keeps every advisory and the lock file as the place to look.
        $app = $this->app->make(ReportBuilder::class)->build(Profile::Development, offline: false);
        $appRun = $this->checkRun($app, 'vulnerable-dependencies');
        $this->assertCount(3, $appRun->result->issues);
        $this->assertSame('composer.lock', $appRun->result->issues[0]->file);
        $this->assertStringNotContainsString('constraint', $appRun->result->issues[0]->message);
    }

    public function test_composer_info_reads_the_composer_json_of_the_given_root(): void
    {
        file_put_contents($this->package.'/composer.json', json_encode([
            'require' => ['php' => '^8.1', 'Acme/Lib' => '^1.2', 'ext-json' => '*'],
            'require-dev' => ['acme/dev-tool' => '^1.0'],
        ]));

        $package = ComposerInfo::detect($this->app, $this->package);

        $this->assertSame($this->package.DIRECTORY_SEPARATOR.'composer.json', $package->composerJsonPath);
        $this->assertSame(['acme/lib', 'acme/dev-tool'], $package->rootRequirements());
        $this->assertSame(['acme/lib' => '^1.2'], $package->runtimeRequirements());

        // Without a root it is the app, which has a composer.json of its own.
        $app = ComposerInfo::detect($this->app);
        $this->assertSame($this->app->basePath().DIRECTORY_SEPARATOR.'composer.json', $app->composerJsonPath);

        // The context chooses the root.
        $this->assertSame($this->package.DIRECTORY_SEPARATOR.'composer.json', (new Context($this->app, Profile::Package, ['root' => $this->package]))->composer()->composerJsonPath);
        $this->assertSame($app->composerJsonPath, (new Context($this->app))->composer()->composerJsonPath);
    }

    public function test_the_audit_looks_at_the_installed_packages_of_the_package_root(): void
    {
        $audit = new FakeComposerAudit(AuditResult::of([]));
        $this->app->instance(ComposerAudit::class, $audit);

        $this->build(offline: false);

        $this->assertTrue($audit->package);
        $this->assertSame($this->package, $audit->basePath);
        $this->assertSame(Status::Passed, $this->checkRun($this->build(offline: false), 'vulnerable-dependencies')->result->status);
    }

    public function test_the_audit_of_a_package_needs_installed_dependencies_and_no_lock_file(): void
    {
        $audit = new ProcessComposerAudit;

        $this->assertSame('There is no composer.lock to audit.', $audit->audit($this->package)->failure);
        $this->assertSame('Dependencies are not installed. Run composer update first.', $audit->audit($this->package, null, true)->failure);
    }

    public function test_the_command_writes_a_json_report_for_the_package(): void
    {
        $file = $this->temporaryDirectory().'/report.json';

        $this->assertSame(0, Artisan::call('scorecard', ['--package' => true, '--root' => $this->package, '--offline' => true, '--format' => 'json', '--output' => $file]));

        $json = (string) file_get_contents($file);
        $report = json_decode($json, true);

        $this->assertNull(ReportSchema::errors($json));
        $this->assertSame('package', $report['profile']);
        $this->assertNull($report['scores']['performance']);
        $this->assertSame('src/WidgetController.php', $report['checks'][array_search('sql-injection-raw', array_column($report['checks'], 'id'), true)]['issues'][0]['file']);
    }

    public function test_the_console_says_how_many_checks_were_not_run(): void
    {
        $this->assertSame(0, Artisan::call('scorecard', ['--package' => true, '--root' => $this->package, '--offline' => true]));

        $output = Artisan::output();

        $this->assertStringContainsString('profile package', $output);
        $this->assertMatchesRegularExpression('/\d+ checks need a running app and are not run for a package\./', $output);
        $this->assertStringNotContainsString('Skipped app-key-set', $output, 'one line instead of one per check');
        $this->assertStringContainsString('src/WidgetController.php', $output);
    }

    public function test_the_html_and_agent_reports_group_the_skipped_checks_too(): void
    {
        $this->assertSame(0, Artisan::call('scorecard', ['--package' => true, '--root' => $this->package, '--offline' => true, '--format' => 'html']));
        $this->assertMatchesRegularExpression('/\d+ checks need a running app and are not run for a package\./', Artisan::output());

        $this->assertSame(0, Artisan::call('scorecard', ['--package' => true, '--root' => $this->package, '--offline' => true, '--format' => 'agent']));
        $agent = Artisan::output();
        $this->assertStringContainsString('Profile: package', $agent);
        $this->assertMatchesRegularExpression('/Not scored: \d+ checks need a running app and are not run for a package\./', $agent);
    }

    public function test_the_badge_says_it_rates_a_package(): void
    {
        $dir = $this->temporaryDirectory();

        $this->assertSame(0, Artisan::call('scorecard', ['--package' => true, '--root' => $this->package, '--offline' => true, '--badge' => $dir.'/b.svg', '--badge-json' => $dir.'/b.json']));

        $this->assertStringContainsString('laravel scorecard (package)', (string) file_get_contents($dir.'/b.svg'));
        $this->assertNotFalse(simplexml_load_string((string) file_get_contents($dir.'/b.svg')));
        $this->assertSame('laravel scorecard (package)', json_decode((string) file_get_contents($dir.'/b.json'), true)['label']);
    }

    public function test_the_baseline_of_a_package_lives_in_its_root(): void
    {
        $this->assertSame(0, Artisan::call('scorecard:baseline', ['--package' => true, '--root' => $this->package, '--offline' => true]));

        $this->assertFileExists($this->package.'/scorecard-baseline.json');
        $this->assertStringContainsString('src/WidgetController.php', (string) file_get_contents($this->package.'/scorecard-baseline.json'));

        // Every issue is known now, so --fail-on has nothing new to fail on.
        $this->assertSame(0, Artisan::call('scorecard', ['--package' => true, '--root' => $this->package, '--offline' => true, '--fail-on' => 'low']));
        $this->assertStringContainsString('known', Artisan::output());

        file_put_contents($this->package.'/src/Other.php', "<?php\n\nnamespace Acme\\Widgets;\n\nclass Other\n{\n    public function run(): void\n    {\n        dump(1);\n    }\n}\n");
        $this->assertSame(1, Artisan::call('scorecard', ['--package' => true, '--root' => $this->package, '--offline' => true, '--fail-on' => 'low']));
    }

    public function test_the_options_are_checked(): void
    {
        $this->assertSame(2, Artisan::call('scorecard', ['--package' => true, '--production' => true, '--root' => $this->package]));
        $this->assertStringContainsString('--package and --production cannot be used together', Artisan::output());

        $this->assertSame(2, Artisan::call('scorecard', ['--root' => $this->package]));
        $this->assertStringContainsString('--root needs --package.', Artisan::output());

        $empty = $this->temporaryDirectory();
        $this->assertSame(2, Artisan::call('scorecard', ['--package' => true, '--root' => $empty]));
        $this->assertStringContainsString('There is no composer.json in '.$empty, Artisan::output());

        $this->assertSame(2, Artisan::call('scorecard:baseline', ['--package' => true, '--root' => $empty]));
    }

    public function test_the_reports_suggest_commands_that_work_for_a_package(): void
    {
        $report = $this->build();
        $command = 'php artisan scorecard --package --root='.Invocation::quote($this->package);

        $this->assertSame($command, $report->command);
        $this->assertSame(['--offline'], $report->rerunOptions);

        $agent = (new AgentRenderer)->render($report);
        $this->assertStringContainsString('Verify: `'.$command.' --only=sql-injection-raw`', $agent);
        $this->assertStringContainsString('run `'.$command.' --format=agent` again', $agent);
        $this->assertStringNotContainsString('`php artisan scorecard --only=', $agent);
        $this->assertStringNotContainsString('`php artisan scorecard --format=', $agent);

        $json = json_decode((new JsonRenderer)->render($report), true);
        foreach ($json['checks'] as $check) {
            $this->assertSame($command.' --only='.$check['id'], $check['verify']);
        }
    }

    public function test_in_the_package_directory_the_suggested_command_uses_testbench(): void
    {
        $previous = (string) getcwd();
        chdir($this->package);

        try {
            $this->assertSame('vendor/bin/testbench scorecard --package', $this->build()->command);
            $this->assertSame('vendor/bin/testbench scorecard:baseline --package', Invocation::command('scorecard:baseline', $this->package));
        } finally {
            chdir($previous);
        }

        $this->assertSame('php artisan scorecard', Invocation::command('scorecard'));
    }

    private function build(bool $offline = true): Report
    {
        return $this->app->make(ReportBuilder::class)->build(Profile::Package, offline: $offline, root: $this->package);
    }

    private function checkRun(Report $report, string $id): CheckRun
    {
        foreach ($report->runs as $run) {
            if ($run->check->id() === $id) {
                return $run;
            }
        }

        $this->fail("No check {$id}.");
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }

    private function writePackage(string $root): void
    {
        foreach (['src', 'config', 'tests', 'vendor/acme/other'] as $directory) {
            mkdir($root.'/'.$directory, 0775, true);
        }

        file_put_contents($root.'/composer.json', json_encode([
            'name' => 'acme/widgets',
            'autoload' => ['psr-4' => ['Acme\\Widgets\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
            'require' => ['php' => '^8.1'],
        ]));

        file_put_contents($root.'/src/WidgetController.php', <<<'PHP'
<?php

namespace Acme\Widgets;

use Illuminate\Support\Facades\DB;

class WidgetController
{
    public function show(int|string $id)
    {
        dd($id);
        $key = env('WIDGET_KEY');

        return DB::select("select * from widgets where id = $id");
    }
}
PHP);
        file_put_contents($root.'/config/widgets.php', "<?php\n\nreturn ['key' => env('WIDGET_KEY')];\n");
        file_put_contents($root.'/tests/ExampleTest.php', "<?php\n\ndd('tests are not the package');\n");
        file_put_contents($root.'/vendor/acme/other/Other.php', "<?php\n\ndd('neither is vendor');\n");
    }
}
