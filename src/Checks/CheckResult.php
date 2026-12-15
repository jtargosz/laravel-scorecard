<?php

namespace Jtargosz\Scorecard\Checks;

use InvalidArgumentException;

final class CheckResult
{
    /**
     * @param  list<Issue>  $issues
     * @param  list<SuppressedIssue>  $suppressed
     */
    private function __construct(
        public readonly Status $status,
        public readonly array $issues = [],
        public readonly ?string $reason = null,
        public readonly array $suppressed = [],
    ) {}

    public static function passed(): self
    {
        return new self(Status::Passed);
    }

    public static function failed(Issue ...$issues): self
    {
        if ($issues === []) {
            throw new InvalidArgumentException('A failed check needs at least one issue.');
        }

        // Two env() calls on one line are one thing to fix, so equal issues
        // are kept once.
        $unique = [];

        foreach ($issues as $issue) {
            $unique[serialize([$issue->message, $issue->file, $issue->line, $issue->snippet, $issue->configKey])] ??= $issue;
        }

        return new self(Status::Failed, array_values($unique));
    }

    public static function skipped(string $reason): self
    {
        return new self(Status::Skipped, [], $reason);
    }

    public static function error(string $message): self
    {
        return new self(Status::Error, [], $message);
    }

    public static function disabled(): self
    {
        return new self(Status::Disabled, [], 'Disabled in config/scorecard.php.');
    }

    /**
     * The same failed result with some issues silenced. A check whose issues
     * are all silenced passes.
     *
     * @param  list<Issue>  $issues  issues that still count
     * @param  list<SuppressedIssue>  $suppressed
     */
    public function withSuppressed(array $issues, array $suppressed): self
    {
        if ($suppressed === []) {
            return $this;
        }

        return new self($issues === [] ? Status::Passed : Status::Failed, $issues, $this->reason, $suppressed);
    }
}
