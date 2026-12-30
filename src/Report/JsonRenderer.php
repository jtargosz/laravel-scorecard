<?php

namespace Jtargosz\Scorecard\Report;

use DateTimeInterface;
use Jtargosz\Scorecard\Baseline\Fingerprint;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Checks\SuppressedIssue;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;

/**
 * Machine-readable report. The shape is described by
 * resources/schema/report-v1.schema.json; bump schemaVersion on any
 * breaking change.
 */
final class JsonRenderer
{
    public const SCHEMA_VERSION = 1;

    /**
     * Snippets quote the scanned files, which may not be UTF-8, so invalid
     * bytes become U+FFFD instead of failing the whole report.
     */
    public const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    public function render(Report $report): string
    {
        return json_encode($this->toArray($report), self::JSON_FLAGS | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Report $report): array
    {
        $scores = [];
        foreach (Category::cases() as $category) {
            $scores[$category->value] = $report->scores->category($category);
        }
        $scores['overall'] = $report->scores->overall;

        // Failed suggestions never change the score, so they are counted apart,
        // as in the console and the MCP summary.
        $suggestions = count($report->suggestions());
        $summary = [
            'total' => count($report->runs),
            'passed' => count($report->withStatus(Status::Passed)),
            'failed' => count($report->withStatus(Status::Failed)) - $suggestions,
            'suggestions' => $suggestions,
            'skipped' => count($report->withStatus(Status::Skipped)),
            'error' => count($report->withStatus(Status::Error)),
            'disabled' => count($report->withStatus(Status::Disabled)),
        ];

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'scoreModel' => ScoreCalculator::MODEL_VERSION,
            'tool' => ['name' => 'laravel-scorecard', 'version' => $report->toolVersion],
            'app' => [
                'laravel' => $report->laravelVersion,
                'php' => $report->phpVersion,
                'environment' => $report->environment,
            ],
            'profile' => $report->profile->value,
            'generatedAt' => $report->generatedAt->format(DateTimeInterface::ATOM),
            'scores' => $scores,
            'summary' => $summary,
            'baseline' => $report->baselineFile === null ? null : [
                'file' => $report->baselineFile,
                'known' => $report->knownIssueCount(),
                'new' => $report->newIssueCount(),
            ],
            'checks' => array_map(fn (CheckRun $run): array => $this->check($report, $run), $report->runs),
            'notes' => $report->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function check(Report $report, CheckRun $run): array
    {
        $check = $run->check;
        $issues = $run->result->issues;
        $fingerprints = Fingerprint::forIssues($check->id(), $issues);

        return [
            'id' => $check->id(),
            'title' => $check->title(),
            'category' => $check->category()->value,
            'severity' => $check->severity()->value,
            'status' => $run->result->status->value,
            'reason' => $run->result->reason,
            'impact' => $report->impact($run),
            'productionOnly' => $check->productionOnly(),
            'precision' => $check->precision(),
            'why' => $check->why(),
            'fix' => $check->fixSteps(),
            'verify' => $report->verifyCommand($check),
            'suppressed' => array_map(
                static fn (SuppressedIssue $suppressed): array => [
                    'message' => $suppressed->issue->message,
                    'file' => $suppressed->issue->file,
                    'line' => $suppressed->issue->line,
                    'reason' => $suppressed->reason,
                    'source' => $suppressed->source,
                ],
                $run->result->suppressed
            ),
            'issues' => array_map(
                static fn (Issue $issue, string $fingerprint): array => [
                    'message' => $issue->message,
                    'file' => $issue->file,
                    'line' => $issue->line,
                    'snippet' => $issue->snippet,
                    'configKey' => $issue->configKey,
                    'config' => $report->configLocation($issue)?->toArray(),
                    'fingerprint' => $fingerprint,
                    'baselined' => isset($report->baselined[$fingerprint]),
                ],
                $issues,
                $fingerprints
            ),
        ];
    }
}
