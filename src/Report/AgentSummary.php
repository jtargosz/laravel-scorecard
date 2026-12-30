<?php

namespace Jtargosz\Scorecard\Report;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\CheckRun;

/**
 * A compact report for AI agents: scores and the checks to fix first, in
 * fix order. Used by the run_scorecard MCP tool. Holds the same data as the
 * agent format, never any secret value.
 */
final class AgentSummary
{
    public const DEFAULT_LIMIT = 10;

    public const MAX_LIMIT = 50;

    /**
     * Issues listed per fix. A legacy app can have hundreds of issues in one
     * check, and MCP clients warn about or move large results out of the
     * conversation (Claude Code above 10,000 and 25,000 tokens).
     */
    public const MAX_ISSUES_PER_FIX = 20;

    public const RULES = [
        'Fix the cause in the code or the config.',
        'Do not add scorecard-ignore comments, ignore rules, disabled checks or a new baseline unless the user asks for it.',
        'Never print, log or commit secret values such as APP_KEY, passwords or API tokens.',
        'Suggestions do not change the score; ask the user before applying them.',
        'After each fix, call run_check with the check id to confirm it.',
        'A fix with moreIssues lists only its first issues, new ones before known ones. Fix those, then call run_check to get the next ones.',
    ];

    /**
     * New issues of a run beyond the ones a fix lists.
     */
    public static function moreNewIssues(Report $report, CheckRun $run): int
    {
        $new = 0;

        foreach (array_keys($run->result->issues) as $index) {
            if (! $report->isBaselined($run, $index)) {
                $new++;
            }
        }

        // New issues come first, so the listed ones are new as long as there are any.
        return max(0, $new - self::MAX_ISSUES_PER_FIX);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Report $report, int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $fixes = $report->fixOrder();

        $scores = [];
        foreach (Category::cases() as $category) {
            $scores[$category->value] = $report->scores->category($category);
        }
        $scores['overall'] = $report->scores->overall;

        return [
            'profile' => $report->profile->value,
            'scores' => $scores,
            'summary' => [
                'checks' => count($report->runs),
                'passed' => count($report->withStatus(Status::Passed)),
                'failed' => count($fixes),
                'skipped' => count($report->withStatus(Status::Skipped)),
                'errors' => count($report->withStatus(Status::Error)),
            ],
            'baseline' => $report->baselineFile === null ? null : [
                'file' => $report->baselineFile,
                'known' => $report->knownIssueCount(),
                'new' => $report->newIssueCount(),
            ],
            'fixes' => array_map(fn (CheckRun $run): array => $this->fix($report, $run), array_slice($fixes, 0, $limit)),
            'moreFixes' => max(0, count($fixes) - $limit),
            'suggestions' => array_map(static fn (CheckRun $run): string => $run->check->id(), $report->suggestions()),
            'crashedChecks' => array_map(
                static fn (CheckRun $run): array => ['check' => $run->check->id(), 'reason' => $run->result->reason],
                $report->withStatus(Status::Error)
            ),
            'notes' => $report->notes,
            'rules' => self::RULES,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fix(Report $report, CheckRun $run): array
    {
        $check = $run->check;
        $issues = [];

        // New issues first; keys are kept, so the baseline lookup gets the right index.
        foreach (array_slice($report->issuesNewFirst($run), 0, self::MAX_ISSUES_PER_FIX, true) as $index => $issue) {
            $issues[] = [
                'message' => $issue->message,
                'location' => $report->location($issue),
                'snippet' => $issue->snippet,
                'known' => $report->isBaselined($run, $index),
            ];
        }

        return [
            'check' => $check->id(),
            'title' => $check->title(),
            'category' => $check->category()->value,
            'severity' => $check->severity()->value,
            'impact' => $report->impact($run) ?? 0,
            'why' => $check->why(),
            'issues' => $issues,
            'moreIssues' => max(0, count($run->result->issues) - self::MAX_ISSUES_PER_FIX),
            'moreNewIssues' => self::moreNewIssues($report, $run),
            'fix' => $check->fixSteps(),
            'verify' => $report->verifyCommand($check),
        ];
    }
}
