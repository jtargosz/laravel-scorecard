<?php

namespace Jtargosz\Scorecard\Report;

use DateTimeImmutable;
use Jtargosz\Scorecard\Baseline\Fingerprint;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Compat\ConfigLocation;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Scoring\Scores;

final class Report
{
    public readonly DateTimeImmutable $generatedAt;

    /** @var array<int, list<string>> */
    private array $fingerprints = [];

    /**
     * @param  list<CheckRun>  $runs
     * @param  array<string, int>  $impacts  overall points gained per failed check id
     * @param  list<string>  $notes  things the user should know that are not issues
     * @param  array<string, ConfigLocation>  $configLocations  keyed by config key
     * @param  array<string, true>  $baselined  fingerprints of issues found in the baseline
     * @param  string|null  $baselineFile  the baseline in use, null when none
     * @param  list<string>  $rerunOptions  options that repeat this run, such as --offline, for commands the report suggests
     * @param  string  $command  runs the scorecard on the same project again
     */
    public function __construct(
        public readonly string $toolVersion,
        public readonly string $laravelVersion,
        public readonly string $phpVersion,
        public readonly string $environment,
        public readonly Profile $profile,
        public readonly array $runs,
        public readonly Scores $scores,
        public readonly array $impacts = [],
        public readonly array $notes = [],
        ?DateTimeImmutable $generatedAt = null,
        public readonly array $configLocations = [],
        public readonly array $baselined = [],
        public readonly ?string $baselineFile = null,
        public readonly array $rerunOptions = [],
        public readonly string $command = 'php artisan scorecard',
    ) {
        $this->generatedAt = $generatedAt ?? new DateTimeImmutable;
    }

    /**
     * The command that confirms the fix of a check.
     */
    public function verifyCommand(Check $check): string
    {
        return $this->profile === Profile::Package
            ? $this->command.' --only='.$check->id()
            : $check->verify();
    }

    /**
     * Fingerprints of the issues of a run, in issue order.
     *
     * @return list<string>
     */
    public function fingerprints(CheckRun $run): array
    {
        return $this->fingerprints[spl_object_id($run)] ??= Fingerprint::forIssues($run->check->id(), $run->result->issues);
    }

    public function isBaselined(CheckRun $run, int $index): bool
    {
        $fingerprint = $this->fingerprints($run)[$index] ?? null;

        return $fingerprint !== null && isset($this->baselined[$fingerprint]);
    }

    /**
     * The issues of a run with the ones that are not in the baseline first,
     * each group in its original order. Keys are the original indexes, which
     * isBaselined() needs. Lists cut to a few issues show the new ones.
     *
     * @return array<int, Issue>
     */
    public function issuesNewFirst(CheckRun $run): array
    {
        $new = [];
        $known = [];

        foreach ($run->result->issues as $index => $issue) {
            if ($this->isBaselined($run, $index)) {
                $known[$index] = $issue;
            } else {
                $new[$index] = $issue;
            }
        }

        return $new + $known;
    }

    /**
     * Issues of scored failed checks that are not in the baseline, at the
     * given severity or higher. Every issue is new without a baseline.
     */
    public function newIssueCount(?Severity $atLeast = null): int
    {
        return $this->countIssues(false, $atLeast);
    }

    public function knownIssueCount(): int
    {
        return $this->countIssues(true, null);
    }

    private function countIssues(bool $known, ?Severity $atLeast): int
    {
        $count = 0;

        foreach ($this->fixOrder() as $run) {
            if ($atLeast !== null && $run->check->severity()->rank() > $atLeast->rank()) {
                continue;
            }

            foreach (array_keys($run->result->issues) as $index) {
                if ($this->isBaselined($run, $index) === $known) {
                    $count++;
                }
            }
        }

        return $count;
    }

    public function configLocation(Issue $issue): ?ConfigLocation
    {
        return $issue->configKey !== null ? ($this->configLocations[$issue->configKey] ?? null) : null;
    }

    /**
     * A file and line to attach the issue to in SARIF and GitHub annotations:
     * the issue's own file, the config file line, the .env.example line, or
     * the config file without a line. Null when none of them is known.
     *
     * @return array{file: string, line: int|null}|null
     */
    public function sourceLocation(Issue $issue): ?array
    {
        if ($issue->file !== null) {
            return ['file' => str_replace('\\', '/', $issue->file), 'line' => $issue->line];
        }

        $config = $this->configLocation($issue);

        if ($config === null) {
            return null;
        }

        if ($config->file !== null && $config->line !== null) {
            return ['file' => $config->file, 'line' => $config->line];
        }

        if ($config->env !== null && $config->envExampleLine !== null) {
            return ['file' => '.env.example', 'line' => $config->envExampleLine];
        }

        return $config->file !== null ? ['file' => $config->file, 'line' => null] : null;
    }

    /**
     * Where to fix an issue: a file and line, or a config file and its env variable.
     */
    public function location(Issue $issue): ?string
    {
        if ($issue->file === null && ($location = $this->configLocation($issue)) !== null) {
            return $location->describe();
        }

        return $issue->location();
    }

    /**
     * @return list<CheckRun>
     */
    public function withStatus(Status $status): array
    {
        return array_values(array_filter(
            $this->runs,
            static fn (CheckRun $run): bool => $run->result->status === $status
        ));
    }

    public function impact(CheckRun $run): ?int
    {
        return $this->impacts[$run->check->id()] ?? null;
    }

    /**
     * Failed suggestions. They never change the score.
     *
     * @return list<CheckRun>
     */
    public function suggestions(): array
    {
        return array_values(array_filter(
            $this->withStatus(Status::Failed),
            static fn (CheckRun $run): bool => $run->check->severity() === Severity::Suggestion
        ));
    }

    /**
     * Checks with issues silenced by scorecard-ignore comments.
     *
     * @return list<CheckRun>
     */
    public function withSuppressed(): array
    {
        return array_values(array_filter($this->runs, static fn (CheckRun $run): bool => $run->result->suppressed !== []));
    }

    /**
     * Failed checks that count, in fix order: biggest score gain first,
     * then severity. Suggestions are listed separately.
     *
     * @return list<CheckRun>
     */
    public function fixOrder(): array
    {
        $failed = array_values(array_filter(
            $this->withStatus(Status::Failed),
            static fn (CheckRun $run): bool => $run->check->severity() !== Severity::Suggestion
        ));

        usort($failed, function (CheckRun $a, CheckRun $b): int {
            return [-($this->impact($a) ?? 0), $a->check->severity()->rank(), $a->check->id()]
                <=> [-($this->impact($b) ?? 0), $b->check->severity()->rank(), $b->check->id()];
        });

        return $failed;
    }
}
