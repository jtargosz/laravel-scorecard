<?php

namespace Jtargosz\Scorecard\Report;

use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Scoring\Scores;

final class Report
{
    /**
     * @param  list<CheckRun>  $runs
     */
    public function __construct(
        public readonly string $toolVersion,
        public readonly string $laravelVersion,
        public readonly string $phpVersion,
        public readonly string $environment,
        public readonly Profile $profile,
        public readonly array $runs,
        public readonly Scores $scores,
    ) {}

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
}
