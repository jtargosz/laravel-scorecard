<?php

namespace Jtargosz\Scorecard\Checks;

use InvalidArgumentException;

final class CheckResult
{
    /**
     * @param  list<Issue>  $issues
     */
    private function __construct(
        public readonly Status $status,
        public readonly array $issues = [],
        public readonly ?string $reason = null,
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

        return new self(Status::Failed, array_values($issues));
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
}
