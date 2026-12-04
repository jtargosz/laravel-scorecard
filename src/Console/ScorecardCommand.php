<?php

namespace Jtargosz\Scorecard\Console;

use Illuminate\Console\Command;
use Jtargosz\Scorecard\Engine\CheckRegistry;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Report\ConsoleRenderer;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Report\Terminal;
use Jtargosz\Scorecard\Scorecard;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;

class ScorecardCommand extends Command
{
    /** @var string */
    protected $signature = 'scorecard
        {--production : Score with the production profile, even outside production}';

    /** @var string */
    protected $description = 'Score your Laravel app for security, performance and reliability';

    public function handle(CheckRegistry $registry, Runner $runner, ScoreCalculator $calculator): int
    {
        $profile = $this->profile();
        $context = new Context($this->laravel, $profile, $this->options());

        $runs = $runner->run(
            $registry->all(),
            $context,
            array_values(array_map('strval', (array) config('scorecard.disabled', [])))
        );

        $report = new Report(
            Scorecard::version(),
            $this->laravel->version(),
            PHP_VERSION,
            $this->laravel->environment(),
            $profile,
            $runs,
            $calculator->calculate($runs),
        );

        (new ConsoleRenderer(Terminal::supportsUnicode()))->render($report, $this->output);

        return self::SUCCESS;
    }

    private function profile(): Profile
    {
        $productionEnvironments = (array) config('scorecard.production_environments', ['production']);

        return $this->option('production') || in_array($this->laravel->environment(), $productionEnvironments, true)
            ? Profile::Production
            : Profile::Development;
    }
}
