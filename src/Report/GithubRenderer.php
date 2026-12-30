<?php

namespace Jtargosz\Scorecard\Report;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Severity;

/**
 * GitHub Actions workflow commands. Each issue becomes an annotation on the
 * pull request, which also works in private repositories without Code
 * Scanning. Issues in the baseline are left out, so only new ones show.
 *
 * GitHub keeps only the first 10 errors, 10 warnings and 10 notices of a
 * step. The summary comes first, so it always shows, and it says how many
 * issues did not fit. Issues are in fix order, so the ones that matter most
 * get the annotations.
 */
final class GithubRenderer
{
    public const PER_TYPE_LIMIT = 10;

    public function render(Report $report): string
    {
        $lines = [];
        $counts = ['error' => 0, 'warning' => 0, 'notice' => 0];

        // Suggestions do not count, an annotation on every pull request would be noise.
        foreach ($report->fixOrder() as $run) {
            $check = $run->check;
            $severity = $check->severity();
            $steps = $check->fixSteps();

            foreach ($run->result->issues as $index => $issue) {
                if ($report->isBaselined($run, $index)) {
                    continue;
                }

                $properties = [];
                $location = $report->sourceLocation($issue);

                if ($location !== null) {
                    $properties[] = 'file='.self::property($location['file']);

                    if ($location['line'] !== null) {
                        $properties[] = 'line='.$location['line'];
                    }
                }

                $properties[] = 'title='.self::property(sprintf('%s (%s)', $check->id(), $severity->value));

                $message = $issue->message.($steps !== [] ? "\nFix: ".$steps[0] : '');
                $command = self::command($severity);
                $counts[$command]++;

                $lines[] = sprintf('::%s %s::%s', $command, implode(',', $properties), self::data($message));
            }
        }

        $scores = [];
        foreach (Category::cases() as $category) {
            $scores[] = $category->value.' '.($report->scores->category($category) ?? 'n/a');
        }
        $scores[] = 'overall '.($report->scores->overall ?? 'n/a');

        $summary = implode(' · ', $scores);

        if ($report->baselineFile !== null) {
            $summary .= sprintf(' · %d known issues in %s', $report->knownIssueCount(), $report->baselineFile);
        }

        // The summary is a notice too, so one notice less fits.
        $hidden = max(0, $counts['error'] - self::PER_TYPE_LIMIT)
            + max(0, $counts['warning'] - self::PER_TYPE_LIMIT)
            + max(0, $counts['notice'] - (self::PER_TYPE_LIMIT - 1));

        if ($hidden > 0) {
            $summary .= sprintf(
                ' · %d %s not shown as annotations, GitHub shows %d of each type per step. Run %s to see all.',
                $hidden,
                $hidden === 1 ? 'issue' : 'issues',
                self::PER_TYPE_LIMIT,
                $report->command
            );
        }

        array_unshift($lines, '::notice title=Laravel Scorecard::'.self::data($summary));

        return implode("\n", $lines)."\n";
    }

    private static function command(Severity $severity): string
    {
        return match ($severity) {
            Severity::Critical, Severity::High => 'error',
            Severity::Medium => 'warning',
            Severity::Low, Severity::Suggestion => 'notice',
        };
    }

    /**
     * Escapes the message part of a workflow command.
     */
    public static function data(string $value): string
    {
        return str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $value);
    }

    /**
     * Escapes a property value, where ":" and "," also have a meaning.
     */
    public static function property(string $value): string
    {
        return str_replace([':', ','], ['%3A', '%2C'], self::data($value));
    }
}
