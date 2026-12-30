<?php

namespace Jtargosz\Scorecard\Report;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;

/**
 * Markdown fix plan for AI coding agents. Each item is self-contained:
 * what is wrong, where, why, how to fix it and how to confirm the fix.
 */
final class AgentRenderer
{
    public function render(Report $report): string
    {
        $lines = [
            '# Laravel Scorecard: fix plan',
            '',
            $this->scoreLine($report),
            sprintf('Laravel %s · PHP %s · laravel-scorecard %s', $report->laravelVersion, $report->phpVersion, $report->toolVersion),
        ];

        if ($report->baselineFile !== null) {
            $lines[] = sprintf(
                'Baseline %s: %d known, %d new issues. New issues fail CI; known ones still lower the score.',
                $report->baselineFile,
                $report->knownIssueCount(),
                $report->newIssueCount()
            );
        }

        $lines[] = '';

        // Agents cut long command output, so the rules come before the items.
        array_push($lines, ...$this->rules($report));
        $lines[] = '';

        $items = $report->fixOrder();

        if ($items === []) {
            $lines[] = 'Nothing to fix. Every scored check passes.';
            $lines[] = '';
        } else {
            $lines[] = 'Fix the items in order. After each fix, run its Verify command.';
            $lines[] = '';

            foreach ($items as $number => $run) {
                array_push($lines, ...$this->item($report, $run, $number + 1));
            }
        }

        array_push($lines, ...$this->suggestions($report));
        array_push($lines, ...$this->suppressed($report));
        array_push($lines, ...$this->notScored($report));

        while ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @return list<string>
     */
    private function suggestions(Report $report): array
    {
        $suggestions = $report->suggestions();

        if ($suggestions === []) {
            return [];
        }

        $lines = ['## Suggestions (optional, ask the user before applying them)', ''];

        foreach ($suggestions as $run) {
            $lines[] = sprintf('- %s: %s %s', $run->check->id(), $run->check->why(), implode(' ', $run->check->fixSteps()));
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function suppressed(Report $report): array
    {
        $runs = $report->withSuppressed();

        if ($runs === []) {
            return [];
        }

        $lines = ['## Silenced by the team (not scored, leave them as they are)', ''];

        foreach ($runs as $run) {
            foreach ($run->result->suppressed as $suppressed) {
                $lines[] = sprintf(
                    '- %s at `%s`: %s%s',
                    $run->check->id(),
                    $report->location($suppressed->issue),
                    $suppressed->reason,
                    $suppressed->source === 'config' ? ' (ignore rule in config/scorecard.php)' : ''
                );
            }
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * The agent format for one check, with the profile and options of this run.
     */
    private function rerunCommand(Report $report, string $id): string
    {
        $parts = [$report->command.' --format=agent', '--only='.$id];

        if ($report->profile === Profile::Production) {
            $parts[] = '--production';
        }

        return implode(' ', array_merge($parts, $report->rerunOptions));
    }

    private function scoreLine(Report $report): string
    {
        $parts = ['Profile: '.$report->profile->value];

        foreach (Category::cases() as $category) {
            $parts[] = $category->value.' '.($report->scores->category($category) ?? 'n/a');
        }

        $parts[] = 'overall '.($report->scores->overall ?? 'n/a');

        return implode(' · ', $parts);
    }

    /**
     * @return list<string>
     */
    private function item(Report $report, CheckRun $run, int $number): array
    {
        $check = $run->check;
        $impact = $report->impact($run) ?? 0;

        $lines = [
            sprintf('## %d. [%s] %s (overall +%d)', $number, $check->severity()->value, $check->id(), $impact),
            '',
            'Goal: '.$check->title().'.',
            'Why: '.$check->why(),
            '',
            'Problems:',
        ];

        // New issues first, so a long list of known ones cannot hide the one
        // that fails CI. Keys are kept, so the baseline lookup gets the right index.
        $issues = $report->issuesNewFirst($run);

        foreach (array_slice($issues, 0, AgentSummary::MAX_ISSUES_PER_FIX, true) as $index => $issue) {
            array_push($lines, ...$this->issue($issue, $report->location($issue), $report->isBaselined($run, $index)));
        }

        $more = count($issues) - AgentSummary::MAX_ISSUES_PER_FIX;

        if ($more > 0) {
            $moreNew = AgentSummary::moreNewIssues($report, $run);

            $lines[] = sprintf(
                '- ... and %d more %s of this check%s. Fix the ones above, then run `%s` to list the next ones.',
                $more,
                $more === 1 ? 'issue' : 'issues',
                $report->baselineFile !== null ? sprintf(', %d of them new', $moreNew) : '',
                $this->rerunCommand($report, $check->id())
            );
        }

        $lines[] = '';
        $lines[] = 'Fix:';

        foreach ($check->fixSteps() as $step => $text) {
            $lines[] = sprintf('%d. %s', $step + 1, $text);
        }

        $lines[] = '';
        $lines[] = 'Verify: `'.$report->verifyCommand($check).'`';
        $lines[] = '';

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function issue(Issue $issue, ?string $location, bool $known): array
    {
        $lines = ['- '.$issue->message
            .($location !== null ? ' Where: `'.$location.'`' : '')
            .($known ? ' (known, in the baseline)' : '')];

        if ($issue->snippet !== null && $issue->snippet !== '') {
            $language = match (true) {
                $issue->file !== null && str_ends_with($issue->file, '.blade.php') => 'blade',
                $issue->file !== null && str_ends_with($issue->file, '.php') => 'php',
                default => '',
            };

            $lines[] = '  ```'.$language;
            foreach (explode("\n", str_replace("\r\n", "\n", $issue->snippet)) as $code) {
                $lines[] = '  '.$code;
            }
            $lines[] = '  ```';
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function notScored(Report $report): array
    {
        $lines = [];
        $skipped = $report->withStatus(Status::Skipped);
        $productionOnly = array_filter($skipped, static fn (CheckRun $run): bool => $run->result->reason === Runner::PRODUCTION_ONLY);
        $notForPackages = array_filter($skipped, static fn (CheckRun $run): bool => $run->result->reason === Runner::NOT_FOR_PACKAGES);
        $errors = $report->withStatus(Status::Error);

        if ($notForPackages !== []) {
            $lines[] = sprintf(
                'Not scored: %d %s a running app and %s not run for a package.',
                count($notForPackages),
                count($notForPackages) === 1 ? 'check needs' : 'checks need',
                count($notForPackages) === 1 ? 'is' : 'are'
            );
            $lines[] = '';
        }

        if ($productionOnly !== [] && $report->profile !== Profile::Production) {
            $lines[] = sprintf(
                'Not scored: %d production-only %s. To include %s, run `php artisan scorecard --format=agent --production`.',
                count($productionOnly),
                count($productionOnly) === 1 ? 'check' : 'checks',
                count($productionOnly) === 1 ? 'it' : 'them'
            );
            $lines[] = '';
        }

        if ($errors !== []) {
            $lines[] = 'These checks crashed and were not scored. This is a bug in laravel-scorecard, not in the app. Do not try to fix it, tell the user:';
            foreach ($errors as $run) {
                $lines[] = sprintf('- %s: %s', $run->check->id(), $run->result->reason);
            }
            $lines[] = '';
        }

        foreach ($report->notes as $note) {
            $lines[] = 'Note: '.$note;
        }

        if ($report->notes !== []) {
            $lines[] = '';
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function rules(Report $report): array
    {
        return [
            '## Rules',
            '',
            '- Fix the cause in the application code or configuration.',
            '- Do not disable checks, add `scorecard-ignore` comments or change the baseline unless the user asks for it.',
            '- Never print, log or commit secret values such as APP_KEY, passwords or API tokens.',
            '- When done, run `'.$report->command.' --format=agent` again and report the score change to the user.',
        ];
    }
}
