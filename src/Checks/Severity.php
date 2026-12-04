<?php

namespace Jtargosz\Scorecard\Checks;

enum Severity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Suggestion = 'suggestion';

    /**
     * Points a check of this severity is worth in score model v1.
     */
    public function weight(): int
    {
        return match ($this) {
            self::Critical => 10,
            self::High => 5,
            self::Medium => 3,
            self::Low => 1,
            self::Suggestion => 0,
        };
    }

    /**
     * Highest score a category can have while a check of this severity fails.
     * Critical keeps it red, high keeps it out of green, anything that
     * counts keeps it below a perfect 100.
     */
    public function cap(): ?int
    {
        return match ($this) {
            self::Critical => 49,
            self::High => 89,
            self::Medium, self::Low => 99,
            self::Suggestion => null,
        };
    }

    /**
     * Sort order, most severe first.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Critical => 0,
            self::High => 1,
            self::Medium => 2,
            self::Low => 3,
            self::Suggestion => 4,
        };
    }
}
