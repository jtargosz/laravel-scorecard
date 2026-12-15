<?php

namespace Jtargosz\Scorecard\Scoring;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\CheckRun;

/**
 * Score model v1. Fixed on purpose, so scores compare across projects.
 *
 * - Category score: round(100 * passed weight / (passed + failed weight)).
 *   Skipped, disabled and errored checks do not count. No counted checks: n/a.
 * - Caps: a failing critical keeps the score at 49 or below, a failing high
 *   at 89, a failing medium or low at 99. Suggestions never change a score.
 * - Overall: rounded mean of the categories that have a score, same caps.
 */
final class ScoreCalculator
{
    public const MODEL_VERSION = 1;

    /**
     * @param  list<CheckRun>  $runs
     */
    public function calculate(array $runs): Scores
    {
        $categories = [];

        foreach (Category::cases() as $category) {
            $inCategory = array_values(array_filter(
                $runs,
                static fn (CheckRun $run): bool => $run->check->category() === $category
            ));

            $categories[$category->value] = $this->categoryScore($inCategory);
        }

        $scored = array_filter($categories, static fn (?int $score): bool => $score !== null);
        $overall = $scored === []
            ? null
            : $this->applyCaps((int) round(array_sum($scored) / count($scored)), $runs);

        return new Scores($categories, $overall);
    }

    /**
     * How many points the overall score gains when this one check passes.
     * Zero when a cap from another failing check hides the gain.
     *
     * @param  list<CheckRun>  $runs
     */
    public function impact(array $runs, CheckRun $failed): int
    {
        $before = $this->calculate($runs)->overall ?? 0;

        $fixed = array_map(
            static fn (CheckRun $run): CheckRun => $run === $failed
                ? new CheckRun($run->check, CheckResult::passed())
                : $run,
            $runs
        );

        return max(0, ($this->calculate($fixed)->overall ?? 0) - $before);
    }

    /**
     * @param  list<CheckRun>  $runs
     */
    private function categoryScore(array $runs): ?int
    {
        $passed = 0;
        $failed = 0;
        $counted = false;

        foreach ($runs as $run) {
            $weight = $run->check->severity()->weight();

            // Suggestions weigh nothing, so they do not make a category scored.
            if ($weight === 0) {
                continue;
            }

            if ($run->result->status === Status::Passed) {
                $passed += $weight;
                $counted = true;
            } elseif ($run->result->status === Status::Failed) {
                $failed += $weight;
                $counted = true;
            }
        }

        if (! $counted) {
            return null;
        }

        $score = (int) round(100 * $passed / ($passed + $failed));

        return $this->applyCaps($score, $runs);
    }

    /**
     * @param  list<CheckRun>  $runs
     */
    private function applyCaps(int $score, array $runs): int
    {
        foreach ($runs as $run) {
            $cap = $run->check->severity()->cap();

            if ($run->result->status === Status::Failed && $cap !== null) {
                $score = min($score, $cap);
            }
        }

        return $score;
    }
}
