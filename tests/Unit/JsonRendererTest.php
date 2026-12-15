<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Report\JsonRenderer;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use Jtargosz\Scorecard\Tests\Fixtures\ReportSchema;
use PHPUnit\Framework\TestCase;

class JsonRendererTest extends TestCase
{
    public function test_suggestions_are_counted_apart_from_failed_checks(): void
    {
        $runs = [
            new CheckRun(new FakeCheck('lazy', Category::Performance, Severity::Suggestion), CheckResult::failed(new Issue('Lazy loading.'))),
            new CheckRun(new FakeCheck('broken', Category::Reliability, Severity::Medium), CheckResult::failed(new Issue('Broken.'))),
            new CheckRun(new FakeCheck('fine'), CheckResult::passed()),
            new CheckRun(new FakeCheck('later'), CheckResult::skipped('Not now.')),
        ];
        $report = new Report('dev', '13.0.0', PHP_VERSION, 'testing', Profile::Development, $runs, (new ScoreCalculator)->calculate($runs));

        $json = (new JsonRenderer)->render($report);
        $this->assertNull(ReportSchema::errors($json));

        $summary = json_decode($json, true)['summary'];
        $this->assertSame(
            ['total' => 4, 'passed' => 1, 'failed' => 1, 'suggestions' => 1, 'skipped' => 1, 'error' => 0, 'disabled' => 0],
            $summary
        );
        $this->assertSame($summary['total'], array_sum($summary) - $summary['total']);
    }
}
