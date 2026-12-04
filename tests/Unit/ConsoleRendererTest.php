<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Report\ConsoleRenderer;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

class ConsoleRendererTest extends TestCase
{
    public function test_it_renders_scores_failed_checks_and_summary(): void
    {
        $output = $this->render([
            new CheckRun(
                new FakeCheck('medium-one', Category::Reliability, Severity::Medium),
                CheckResult::failed(new Issue('Medium problem.', file: 'app/Foo.php', line: 12))
            ),
            new CheckRun(
                new FakeCheck('critical-one', Category::Security, Severity::Critical),
                CheckResult::failed(new Issue('Critical problem.', configKey: 'app.key'))
            ),
            new CheckRun(new FakeCheck('prod-only', Category::Performance), CheckResult::skipped(Runner::PRODUCTION_ONLY)),
            new CheckRun(new FakeCheck('broken', Category::Performance), CheckResult::error('RuntimeException: boom')),
        ]);

        $this->assertStringContainsString('Laravel 13.0.0 | PHP 8.4.0 | env local | profile development', $output);
        $this->assertStringContainsString('Overall  0 / 100', $output);
        $this->assertStringContainsString('n/a', $output);
        $this->assertStringContainsString('Failed checks (2)', $output);
        $this->assertStringContainsString('Medium problem. (app/Foo.php:12)', $output);
        $this->assertStringContainsString('Critical problem. (config app.key)', $output);
        $this->assertStringContainsString('Fix: Fix critical-one.', $output);
        $this->assertStringContainsString('broken  RuntimeException: boom', $output);
        $this->assertStringContainsString('4 checks: 0 passed, 2 failed, 1 skipped, 0 disabled, 1 errors', $output);
        $this->assertStringContainsString('1 check runs only in production. Add --production to include it.', $output);

        // Most severe first.
        $this->assertLessThan(strpos($output, 'medium-one'), strpos($output, 'critical-one'));
    }

    public function test_it_falls_back_to_ascii_boxes(): void
    {
        $output = $this->render([new CheckRun(new FakeCheck, CheckResult::passed())], unicode: false);

        $this->assertStringContainsString('+-------------+', $output);
        $this->assertStringContainsString('|     100     |', $output);
        $this->assertStringContainsString('OK No failed checks.', $output);
        $this->assertStringNotContainsString('╭', $output);
    }

    public function test_it_uses_box_drawing_characters_when_supported(): void
    {
        $output = $this->render([new CheckRun(new FakeCheck, CheckResult::passed())], unicode: true);

        $this->assertStringContainsString('╭─────────────╮', $output);
        $this->assertStringContainsString('✓ No failed checks.', $output);
    }

    public function test_it_prints_dynamic_text_literally(): void
    {
        $output = $this->render([
            new CheckRun(new FakeCheck('xss'), CheckResult::failed(new Issue('Found <script> in <info>view</info>.'))),
        ]);

        $this->assertStringContainsString('Found <script> in <info>view</info>.', $output);
    }

    public function test_it_hides_the_production_hint_in_the_production_profile(): void
    {
        $output = $this->render(
            [new CheckRun(new FakeCheck('prod-only'), CheckResult::skipped(Runner::PRODUCTION_ONLY))],
            profile: Profile::Production
        );

        $this->assertStringNotContainsString('--production', $output);
    }

    /**
     * @param  list<CheckRun>  $runs
     */
    private function render(array $runs, bool $unicode = true, Profile $profile = Profile::Development): string
    {
        $report = new Report('dev', '13.0.0', '8.4.0', 'local', $profile, $runs, (new ScoreCalculator)->calculate($runs));
        $buffer = new BufferedOutput;

        (new ConsoleRenderer($unicode))->render($report, $buffer);

        return $buffer->fetch();
    }
}
