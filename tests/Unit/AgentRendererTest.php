<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use DateTimeImmutable;
use Jtargosz\Scorecard\Baseline\Fingerprint;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Report\AgentRenderer;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use PHPUnit\Framework\TestCase;

class AgentRendererTest extends TestCase
{
    private const SNAPSHOTS = __DIR__.'/../Fixtures/snapshots/';

    public function test_fix_plan_matches_the_snapshot(): void
    {
        $runs = [
            new CheckRun(
                new FakeCheck('debug-calls-left', Category::Reliability, Severity::Medium),
                CheckResult::failed(new Issue('dd() left in code.', 'app/Http/Controllers/UserController.php', 12, 'dd($user);'))
            ),
            new CheckRun(
                new FakeCheck('app-key-set', Category::Security, Severity::Critical),
                CheckResult::failed(new Issue('APP_KEY is not set.', configKey: 'app.key'))
            ),
            new CheckRun(new FakeCheck('csrf-protection'), CheckResult::passed()),
            new CheckRun(new FakeCheck('config-cached', Category::Performance), CheckResult::skipped(Runner::PRODUCTION_ONLY)),
            new CheckRun(new FakeCheck('broken', Category::Performance), CheckResult::error('RuntimeException: boom')),
        ];

        $this->assertSnapshot('agent-fix-plan.md', (new AgentRenderer)->render($this->report($runs)));
    }

    public function test_nothing_to_fix(): void
    {
        $output = (new AgentRenderer)->render($this->report([new CheckRun(new FakeCheck, CheckResult::passed())]));

        $this->assertStringContainsString('Nothing to fix. Every scored check passes.', $output);
        $this->assertStringContainsString('## Rules', $output);
    }

    public function test_biggest_gain_comes_first(): void
    {
        $output = (new AgentRenderer)->render($this->report([
            new CheckRun(new FakeCheck('small', Category::Reliability, Severity::Low), CheckResult::failed(new Issue('Small.'))),
            new CheckRun(new FakeCheck('big', Category::Reliability, Severity::Critical), CheckResult::failed(new Issue('Big.'))),
        ]));

        $this->assertLessThan(strpos($output, '] small'), strpos($output, '] big'));
    }

    public function test_the_rules_come_before_the_first_item(): void
    {
        // Agents cut long command output, and the rules must survive that.
        $output = (new AgentRenderer)->render($this->report([
            new CheckRun(new FakeCheck('big', Category::Reliability, Severity::Critical), CheckResult::failed(new Issue('Big.'))),
        ]));

        $this->assertLessThan(strpos($output, '## 1.'), strpos($output, '## Rules'));
        $this->assertSame(1, substr_count($output, '## Rules'));
    }

    public function test_each_item_lists_a_bounded_number_of_issues(): void
    {
        $issues = array_map(fn (int $line) => new Issue('dd() left in code.', 'app/Debug.php', $line, 'dd($x'.$line.');'), range(1, 25));
        $runs = [new CheckRun(new FakeCheck('debug-calls-left', Category::Reliability), CheckResult::failed(...$issues))];

        $output = (new AgentRenderer)->render($this->report($runs));

        $this->assertSame(20, substr_count($output, 'dd() left in code.'));
        $this->assertStringContainsString('dd($x20);', $output);
        $this->assertStringNotContainsString('dd($x21);', $output);
        $this->assertStringContainsString(
            '- ... and 5 more issues of this check. Fix the ones above, then run `php artisan scorecard --format=agent --only=debug-calls-left` to list the next ones.',
            $output
        );

        $production = (new AgentRenderer)->render($this->report($runs, Profile::Production));
        $this->assertStringContainsString('`php artisan scorecard --format=agent --only=debug-calls-left --production`', $production);
    }

    public function test_new_issues_come_before_known_ones(): void
    {
        // A legacy app: 25 issues in the baseline, then one new issue that fails CI.
        $issues = array_map(fn (int $line) => new Issue('dd() left in code.', 'app/Debug.php', $line, 'dd($x'.$line.');'), range(1, 26));
        $runs = [new CheckRun(new FakeCheck('debug-calls-left', Category::Reliability), CheckResult::failed(...$issues))];
        $known = array_fill_keys(array_slice(Fingerprint::forIssues('debug-calls-left', $issues), 0, 25), true);

        $report = new Report(
            '0.1.0', '13.0.0', '8.4.0', 'local', Profile::Development, $runs, (new ScoreCalculator)->calculate($runs),
            baselined: $known,
            baselineFile: 'scorecard-baseline.json',
            rerunOptions: ['--offline', '--baseline=ci/baseline.json'],
        );

        $output = (new AgentRenderer)->render($report);

        // Shown: the new issue, then known issues 1 to 19.
        $this->assertLessThan(strpos($output, 'dd($x1);'), strpos($output, 'dd($x26);'));
        $this->assertStringContainsString('dd($x19);', $output);
        $this->assertStringNotContainsString('dd($x20);', $output);
        $this->assertStringContainsString(
            '- ... and 6 more issues of this check, 0 of them new. Fix the ones above, then run `php artisan scorecard --format=agent --only=debug-calls-left --offline --baseline=ci/baseline.json` to list the next ones.',
            $output
        );
    }

    /**
     * @param  list<CheckRun>  $runs
     */
    private function report(array $runs, Profile $profile = Profile::Development): Report
    {
        $calculator = new ScoreCalculator;
        $impacts = [];

        foreach ($runs as $run) {
            if ($run->result->status->value === 'failed') {
                $impacts[$run->check->id()] = $calculator->impact($runs, $run);
            }
        }

        return new Report(
            '0.1.0', '13.0.0', '8.4.0', 'local', $profile,
            $runs, $calculator->calculate($runs), $impacts, [], new DateTimeImmutable('2026-12-01T10:00:00+00:00')
        );
    }

    private function assertSnapshot(string $name, string $actual): void
    {
        $path = self::SNAPSHOTS.$name;

        if (! is_file($path) || getenv('UPDATE_SNAPSHOTS')) {
            @mkdir(self::SNAPSHOTS, 0775, true);
            file_put_contents($path, $actual);
            $this->markTestIncomplete("Snapshot {$name} written, review it and run the tests again.");
        }

        $this->assertSame(file_get_contents($path), $actual);
    }
}
