<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;
use Jtargosz\Scorecard\Tests\Fixtures\FakeComposerAudit;
use Jtargosz\Scorecard\Tests\Fixtures\ReportSchema;
use Jtargosz\Scorecard\Tests\TestCase;

class BaselineTest extends TestCase
{
    private string $root;

    private string $baseline;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = $this->temporaryDirectory();
        mkdir($this->root.'/app');
        $this->baseline = $this->root.'/scorecard-baseline.json';

        $this->app->instance(CodeIndex::class, new CodeIndex($this->root, ['app']));
        $this->app->instance(ComposerAudit::class, new FakeComposerAudit(AuditResult::of([])));
        config(['scorecard.baseline' => $this->baseline]);

        // Technical debt: two debug calls and an env() call.
        $this->putCode('app/Legacy.php', "<?php\n\ndd(1);\ndump(2);\n\$key = env('SERVICE_KEY');\n");
    }

    public function test_the_baseline_command_records_every_issue_sorted(): void
    {
        $this->assertSame(0, Artisan::call('scorecard:baseline'));
        $this->assertStringContainsString('written to', Artisan::output());

        $data = json_decode((string) file_get_contents($this->baseline), true);

        $this->assertSame(1, $data['schemaVersion']);
        $this->assertSame('laravel-scorecard', $data['tool']);

        $debt = array_values(array_filter($data['issues'], fn ($issue) => $issue['file'] === 'app/Legacy.php'));
        $this->assertSame(
            ['debug-calls-left', 'debug-calls-left', 'env-call-outside-config'],
            array_column($debt, 'check')
        );

        $checks = array_column($data['issues'], 'check');
        $sorted = $checks;
        sort($sorted);
        $this->assertSame($sorted, $checks);

        // The same issues give the same file.
        $first = file_get_contents($this->baseline);
        Artisan::call('scorecard:baseline');
        $this->assertSame($first, file_get_contents($this->baseline));
    }

    public function test_known_issues_pass_fail_on_and_new_ones_fail_it(): void
    {
        Artisan::call('scorecard:baseline');

        $this->assertSame(0, Artisan::call('scorecard', ['--fail-on' => 'low']));
        $this->assertStringContainsString('0 new issues.', Artisan::output());

        // Moving the old code does not make it new, a second file does.
        $this->putCode('app/Legacy.php', "<?php\n\n// moved down\n\n\ndd(1);\ndump(2);\n\$key = env('SERVICE_KEY');\n");
        $this->putCode('app/Checkout.php', "<?php\n\ndd(\$order);\n");

        $this->assertSame(1, Artisan::call('scorecard', ['--fail-on' => 'low']));
        $output = Artisan::output();

        $this->assertStringContainsString('1 new issue at low severity or higher (not in ', $output);
        $this->assertStringContainsString('[baseline]', $output);
    }

    public function test_the_baseline_does_not_change_the_score(): void
    {
        Artisan::call('scorecard', ['--format' => 'json']);
        $without = json_decode(Artisan::output(), true);

        Artisan::call('scorecard:baseline');
        Artisan::call('scorecard', ['--format' => 'json']);
        $json = Artisan::output();
        $with = json_decode($json, true);

        $this->assertNull(ReportSchema::errors($json));
        $this->assertSame($without['scores'], $with['scores']);
        $this->assertNull($without['baseline']);
        $this->assertSame(0, $with['baseline']['new']);
        $this->assertGreaterThanOrEqual(3, $with['baseline']['known']);

        $debug = collect($with['checks'])->firstWhere('id', 'debug-calls-left');
        $this->assertSame([true, true], array_column($debug['issues'], 'baselined'));
    }

    public function test_no_baseline_counts_every_issue_as_new(): void
    {
        Artisan::call('scorecard:baseline');

        $this->assertSame(1, Artisan::call('scorecard', ['--fail-on' => 'medium', '--no-baseline' => true]));
        $this->assertStringContainsString('3 new issues at medium severity or higher.', Artisan::output());
    }

    public function test_fail_on_uses_the_severity(): void
    {
        $this->putCode('app/Legacy.php', "<?php\n\ndd(1);\n");

        // debug-calls-left is medium.
        $this->assertSame(0, Artisan::call('scorecard', ['--fail-on' => 'high']));
        $this->assertSame(1, Artisan::call('scorecard', ['--fail-on' => 'medium']));
        $this->assertSame(1, Artisan::call('scorecard', ['--fail-on' => 'LOW']));
    }

    public function test_suggestions_never_fail_ci(): void
    {
        // lazy-loading-prevention is a suggestion and fails here.
        $this->putCode('app/Legacy.php', "<?php\n\n\$a = 1;\n");

        $this->assertSame(0, Artisan::call('scorecard', ['--fail-on' => 'low']));
    }

    public function test_invalid_options(): void
    {
        $this->assertSame(2, Artisan::call('scorecard', ['--fail-on' => 'suggestion']));
        $this->assertStringContainsString('--fail-on must be one of: critical, high, medium, low.', Artisan::output());

        $this->assertSame(2, Artisan::call('scorecard', ['--baseline' => $this->root.'/missing.json']));
        $this->assertStringContainsString('does not exist. Create it with `php artisan scorecard:baseline`.', Artisan::output());
    }

    public function test_an_explicit_baseline_path(): void
    {
        $path = $this->root.'/ci/baseline.json';

        $this->assertSame(0, Artisan::call('scorecard:baseline', ['--path' => $path]));
        $this->assertFileExists($path);
        $this->assertFileDoesNotExist($this->baseline);

        $this->assertSame(0, Artisan::call('scorecard', ['--fail-on' => 'low', '--baseline' => $path]));
    }

    public function test_fixed_issues_leave_a_note_about_stale_entries(): void
    {
        Artisan::call('scorecard:baseline');
        $this->putCode('app/Legacy.php', "<?php\n\ndd(1);\n\$key = env('SERVICE_KEY');\n");

        Artisan::call('scorecard');

        $this->assertStringContainsString('no longer matches an issue, it was fixed or changed.', Artisan::output());
    }

    public function test_a_broken_baseline_is_reported_and_not_used(): void
    {
        file_put_contents($this->baseline, '{"not": "a baseline"}');

        $this->assertSame(1, Artisan::call('scorecard', ['--fail-on' => 'medium']));
        $output = Artisan::output();

        $this->assertStringContainsString('could not be read (it is not a laravel-scorecard baseline, version 1), so no baseline was used.', $output);
        $this->assertStringContainsString('3 new issues at medium severity or higher.', $output);
    }

    public function test_the_baseline_can_be_switched_off_in_config(): void
    {
        config(['scorecard.baseline' => null]);

        $this->assertSame(2, Artisan::call('scorecard:baseline'));
        $this->assertStringContainsString('Set "baseline" in config/scorecard.php or pass --path.', Artisan::output());
    }

    private function putCode(string $path, string $contents): void
    {
        file_put_contents($this->root.'/'.$path, $contents);
    }
}
