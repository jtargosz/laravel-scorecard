<?php

namespace Jtargosz\Scorecard;

use Illuminate\Support\ServiceProvider;
use Jtargosz\Scorecard\Console\ScorecardCommand;

class ScorecardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/scorecard.php', 'scorecard');
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/scorecard.php' => $this->app->configPath('scorecard.php'),
        ], 'scorecard-config');

        $this->commands([
            ScorecardCommand::class,
        ]);
    }
}
