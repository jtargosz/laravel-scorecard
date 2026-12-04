<?php

namespace Jtargosz\Scorecard\Checks;

enum Category: string
{
    case Security = 'security';
    case Performance = 'performance';
    case Reliability = 'reliability';

    public function label(): string
    {
        return match ($this) {
            self::Security => 'Security',
            self::Performance => 'Performance',
            self::Reliability => 'Reliability',
        };
    }
}
