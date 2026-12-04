<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use Jtargosz\Scorecard\Scoring\Scores;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use PHPUnit\Framework\TestCase;

class ScoreCalculatorTest extends TestCase
{
    private int $sequence = 0;

    public function test_all_passed_checks_score_100(): void
    {
        $scores = $this->score([
            $this->checkRun(Category::Security, Severity::Critical, Status::Passed),
            $this->checkRun(Category::Performance, Severity::Medium, Status::Passed),
            $this->checkRun(Category::Reliability, Severity::High, Status::Passed),
        ]);

        $this->assertSame(100, $scores->category(Category::Security));
        $this->assertSame(100, $scores->category(Category::Performance));
        $this->assertSame(100, $scores->category(Category::Reliability));
        $this->assertSame(100, $scores->overall);
    }

    public function test_score_is_weighted_by_severity(): void
    {
        // 10 passed out of 10 + 3 = 76.9
        $scores = $this->score([
            $this->checkRun(Category::Security, Severity::Critical, Status::Passed),
            $this->checkRun(Category::Security, Severity::Medium, Status::Failed),
        ]);

        $this->assertSame(77, $scores->category(Category::Security));
    }

    public function test_failing_high_caps_the_score_at_89(): void
    {
        // 100 passed out of 105 = 95.2, capped
        $scores = $this->score([
            ...$this->times(10, Category::Security, Severity::Critical, Status::Passed),
            $this->checkRun(Category::Security, Severity::High, Status::Failed),
        ]);

        $this->assertSame(89, $scores->category(Category::Security));
    }

    public function test_failing_critical_caps_the_score_at_49(): void
    {
        // 200 passed out of 210 = 95.2, capped
        $scores = $this->score([
            ...$this->times(20, Category::Security, Severity::Critical, Status::Passed),
            $this->checkRun(Category::Security, Severity::Critical, Status::Failed),
        ]);

        $this->assertSame(49, $scores->category(Category::Security));
    }

    public function test_failing_low_keeps_the_score_below_100(): void
    {
        // 500 passed out of 501 rounds to 100, but something failed
        $scores = $this->score([
            ...$this->times(50, Category::Security, Severity::Critical, Status::Passed),
            $this->checkRun(Category::Security, Severity::Low, Status::Failed),
        ]);

        $this->assertSame(99, $scores->category(Category::Security));
        $this->assertSame(99, $scores->overall);
    }

    public function test_suggestions_never_change_the_score(): void
    {
        $scores = $this->score([
            $this->checkRun(Category::Performance, Severity::Medium, Status::Passed),
            $this->checkRun(Category::Performance, Severity::Suggestion, Status::Failed),
        ]);

        $this->assertSame(100, $scores->category(Category::Performance));
        $this->assertSame(100, $scores->overall);
    }

    public function test_skipped_disabled_and_errored_checks_do_not_count(): void
    {
        $scores = $this->score([
            $this->checkRun(Category::Security, Severity::Medium, Status::Passed),
            $this->checkRun(Category::Security, Severity::Critical, Status::Skipped),
            $this->checkRun(Category::Security, Severity::Critical, Status::Disabled),
            $this->checkRun(Category::Security, Severity::Critical, Status::Error),
        ]);

        $this->assertSame(100, $scores->category(Category::Security));
    }

    public function test_category_without_counted_checks_is_not_applicable(): void
    {
        $scores = $this->score([
            $this->checkRun(Category::Security, Severity::Medium, Status::Passed),
            $this->checkRun(Category::Performance, Severity::Medium, Status::Skipped),
        ]);

        $this->assertNull($scores->category(Category::Performance));
        $this->assertNull($scores->category(Category::Reliability));
        $this->assertSame(100, $scores->overall);
    }

    public function test_overall_is_not_applicable_without_counted_checks(): void
    {
        $scores = $this->score([
            $this->checkRun(Category::Security, Severity::Medium, Status::Skipped),
        ]);

        $this->assertNull($scores->overall);
    }

    public function test_overall_is_the_rounded_mean_of_scored_categories(): void
    {
        // security 100, reliability 77, performance n/a: (100 + 77) / 2 = 88.5
        $scores = $this->score([
            $this->checkRun(Category::Security, Severity::Medium, Status::Passed),
            $this->checkRun(Category::Reliability, Severity::Critical, Status::Passed),
            $this->checkRun(Category::Reliability, Severity::Medium, Status::Failed),
        ]);

        $this->assertSame(89, $scores->overall);
    }

    public function test_overall_is_capped_by_a_failing_critical(): void
    {
        // security 49, performance 100, reliability 100: mean 83, capped
        $scores = $this->score([
            ...$this->times(20, Category::Security, Severity::Critical, Status::Passed),
            $this->checkRun(Category::Security, Severity::Critical, Status::Failed),
            $this->checkRun(Category::Performance, Severity::Medium, Status::Passed),
            $this->checkRun(Category::Reliability, Severity::Medium, Status::Passed),
        ]);

        $this->assertSame(49, $scores->category(Category::Security));
        $this->assertSame(49, $scores->overall);
    }

    /**
     * @param  list<CheckRun>  $runs
     */
    private function score(array $runs): Scores
    {
        return (new ScoreCalculator)->calculate($runs);
    }

    /**
     * @return list<CheckRun>
     */
    private function times(int $count, Category $category, Severity $severity, Status $status): array
    {
        $runs = [];

        for ($i = 0; $i < $count; $i++) {
            $runs[] = $this->checkRun($category, $severity, $status);
        }

        return $runs;
    }

    private function checkRun(Category $category, Severity $severity, Status $status): CheckRun
    {
        $result = match ($status) {
            Status::Passed => CheckResult::passed(),
            Status::Failed => CheckResult::failed(new Issue('Broken.')),
            Status::Skipped => CheckResult::skipped('Not applicable.'),
            Status::Error => CheckResult::error('Crashed.'),
            Status::Disabled => CheckResult::disabled(),
        };

        return new CheckRun(new FakeCheck('check-'.++$this->sequence, $category, $severity), $result);
    }
}
