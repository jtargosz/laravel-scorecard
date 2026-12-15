<?php

namespace Jtargosz\Scorecard\Checks;

/**
 * An issue the team silenced, with a scorecard-ignore comment ("comment")
 * or an ignore rule in config/scorecard.php ("config").
 */
final class SuppressedIssue
{
    public function __construct(
        public readonly Issue $issue,
        public readonly string $reason,
        public readonly string $source = 'comment',
    ) {}
}
