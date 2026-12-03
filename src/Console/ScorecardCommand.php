<?php

namespace Jtargosz\Scorecard\Console;

use Illuminate\Console\Command;
use Jtargosz\Scorecard\Scorecard;

class ScorecardCommand extends Command
{
    /** @var string */
    protected $signature = 'scorecard';

    /** @var string */
    protected $description = 'Score your Laravel app for security, performance and reliability';

    public function handle(): int
    {
        $this->line('<options=bold>Laravel Scorecard</> '.Scorecard::version());
        $this->line(sprintf(
            'Laravel %s | PHP %s | env %s',
            $this->laravel->version(),
            PHP_VERSION,
            $this->laravel->environment()
        ));

        return self::SUCCESS;
    }
}
