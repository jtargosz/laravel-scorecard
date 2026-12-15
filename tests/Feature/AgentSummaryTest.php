<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Jtargosz\Scorecard\Baseline\Fingerprint;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\ReportBuilder;
use Jtargosz\Scorecard\Report\AgentSummary;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use Jtargosz\Scorecard\Tests\Fixtures\FakeComposerAudit;
use Jtargosz\Scorecard\Tests\TestCase;

class AgentSummaryTest extends TestCase
{
    public function test_it_lists_fixes_in_order_with_a_limit(): void
    {
        $this->app->instance(ComposerAudit::class, new FakeComposerAudit(AuditResult::of([])));
        config(['app.key' => '', 'app.debug' => true]);

        $report = $this->app->make(ReportBuilder::class)->build(Profile::Production);
        $summary = (new AgentSummary)->toArray($report, 2);

        $this->assertSame('production', $summary['profile']);
        $this->assertCount(2, $summary['fixes']);
        $this->assertGreaterThan(0, $summary['moreFixes']);
        $this->assertSame($summary['summary']['failed'], count($summary['fixes']) + $summary['moreFixes']);
        $this->assertGreaterThanOrEqual($summary['fixes'][1]['impact'], $summary['fixes'][0]['impact']);
        $this->assertSame(['app-key-set', 'debug-mode-off'], array_column($summary['fixes'], 'check'));
        $this->assertSame('APP_KEY is not set.', $summary['fixes'][0]['issues'][0]['message']);
        $this->assertStringContainsString('env APP_KEY', (string) $summary['fixes'][0]['issues'][0]['location']);
        $this->assertSame('php artisan scorecard --only=app-key-set', $summary['fixes'][0]['verify']);
        $this->assertSame(AgentSummary::RULES, $summary['rules']);
    }

    public function test_the_limit_is_kept_in_range(): void
    {
        config(['app.key' => '']);
        $report = $this->app->make(ReportBuilder::class)->build(Profile::Development, offline: true);

        $this->assertCount(1, (new AgentSummary)->toArray($report, 0)['fixes']);
        $this->assertLessThanOrEqual(AgentSummary::MAX_LIMIT, count((new AgentSummary)->toArray($report, 1000)['fixes']));
    }

    public function test_each_fix_lists_a_bounded_number_of_issues(): void
    {
        $issues = array_map(
            fn (int $line) => new Issue('dd() is left in the code.', 'app/Debug.php', $line, 'dd($x'.$line.');'),
            range(1, AgentSummary::MAX_ISSUES_PER_FIX + 5)
        );
        $run = new CheckRun(new FakeCheck('debug-calls-left'), CheckResult::failed(...$issues));
        $report = new Report('dev', '13.0.0', PHP_VERSION, 'testing', Profile::Development, [$run], (new ScoreCalculator)->calculate([$run]));

        $fix = (new AgentSummary)->toArray($report)['fixes'][0];

        $this->assertCount(AgentSummary::MAX_ISSUES_PER_FIX, $fix['issues']);
        $this->assertSame(5, $fix['moreIssues']);
        $this->assertSame(5, $fix['moreNewIssues'], 'without a baseline every issue is new');
        $this->assertSame('app/Debug.php:1', $fix['issues'][0]['location']);
    }

    public function test_known_issues_come_after_new_ones(): void
    {
        $issues = array_map(
            fn (int $line) => new Issue('dd() is left in the code.', 'app/Debug.php', $line, 'dd($x'.$line.');'),
            range(1, AgentSummary::MAX_ISSUES_PER_FIX + 2)
        );
        $run = new CheckRun(new FakeCheck('debug-calls-left'), CheckResult::failed(...$issues));
        // Everything but the last issue is in the baseline.
        $known = array_fill_keys(array_slice(Fingerprint::forIssues('debug-calls-left', $issues), 0, -1), true);
        $report = new Report('dev', '13.0.0', PHP_VERSION, 'testing', Profile::Development, [$run], (new ScoreCalculator)->calculate([$run]), baselined: $known, baselineFile: 'scorecard-baseline.json');

        $fix = (new AgentSummary)->toArray($report)['fixes'][0];

        $this->assertSame('app/Debug.php:'.count($issues), $fix['issues'][0]['location']);
        $this->assertFalse($fix['issues'][0]['known']);
        $this->assertTrue($fix['issues'][1]['known']);
        $this->assertSame(2, $fix['moreIssues']);
        $this->assertSame(0, $fix['moreNewIssues']);
    }

    public function test_the_report_keeps_the_options_that_repeat_the_run(): void
    {
        $builder = $this->app->make(ReportBuilder::class);
        $only = ['app-key-set'];

        $this->assertSame([], $builder->build(Profile::Development, $only)->rerunOptions);
        $this->assertSame(['--offline', '--ci'], $builder->build(Profile::Development, $only, offline: true, ci: true)->rerunOptions);
        $this->assertSame(
            ['--baseline=ci/baseline.json'],
            $builder->build(Profile::Development, $only, baselinePath: $this->app->basePath('ci/baseline.json'))->rerunOptions
        );
        $this->assertSame(
            [],
            $builder->build(Profile::Development, $only, baselinePath: $builder->baselinePath())->rerunOptions,
            'the configured baseline needs no option'
        );

        // Without a baseline while the configured one exists, the next run must skip it too.
        $default = (string) $builder->baselinePath();
        file_put_contents($default, '{}');

        try {
            $this->assertSame(['--no-baseline'], $builder->build(Profile::Development, $only)->rerunOptions);
        } finally {
            unlink($default);
        }
    }

    public function test_it_never_contains_the_app_key(): void
    {
        $key = 'base64:'.base64_encode('a-secret-key-that-is-too-short');
        config(['app.key' => $key]);

        $report = $this->app->make(ReportBuilder::class)->build(Profile::Development, offline: true);
        $json = (string) json_encode((new AgentSummary)->toArray($report));

        $this->assertStringNotContainsString('a-secret-key-that-is-too-short', $json);
        $this->assertStringNotContainsString(str_replace('/', '\/', $key), $json);
    }
}
