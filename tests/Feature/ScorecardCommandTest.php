<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Engine\CheckRegistry;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use Jtargosz\Scorecard\Tests\TestCase;

class ScorecardCommandTest extends TestCase
{
    public function test_it_prints_the_header_and_scores(): void
    {
        $exitCode = Artisan::call('scorecard');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Laravel Scorecard', $output);
        $this->assertStringContainsString('Laravel '.$this->app->version(), $output);
        $this->assertStringContainsString('PHP '.PHP_VERSION, $output);
        $this->assertStringContainsString('Security', $output);
        $this->assertStringContainsString('Overall  100 / 100', $output);
        $this->assertStringContainsString('1 check runs only in production.', $output);
    }

    public function test_an_empty_app_key_drops_security_to_49_or_less(): void
    {
        config(['app.key' => '']);

        $runs = (new Runner)->run($this->app->make(CheckRegistry::class)->all(), $this->context());
        $scores = (new ScoreCalculator)->calculate($runs);

        $this->assertLessThanOrEqual(49, $scores->category(Category::Security));
        $this->assertLessThanOrEqual(49, $scores->overall);

        Artisan::call('scorecard');
        $this->assertStringContainsString('app-key-set', Artisan::output());
    }

    public function test_the_production_flag_runs_production_checks(): void
    {
        Artisan::call('scorecard', ['--production' => true]);
        $output = Artisan::output();

        $this->assertStringContainsString('profile production', $output);
        $this->assertStringContainsString('config-cached', $output);
        $this->assertStringContainsString('Configuration is not cached.', $output);
        $this->assertStringContainsString('Fix: Run `php artisan config:cache`', $output);
    }

    public function test_production_environments_come_from_config(): void
    {
        config(['scorecard.production_environments' => ['testing']]);

        Artisan::call('scorecard');

        $this->assertStringContainsString('profile production', Artisan::output());
    }

    public function test_disabled_checks_are_reported(): void
    {
        config(['scorecard.disabled' => ['app-key-set'], 'app.key' => '']);

        Artisan::call('scorecard');
        $output = Artisan::output();

        $this->assertStringContainsString('1 disabled', $output);
        $this->assertStringNotContainsString('APP_KEY is not set.', $output);
    }

    public function test_config_is_merged(): void
    {
        $this->assertSame(['production'], config('scorecard.production_environments'));
        $this->assertSame([], config('scorecard.disabled'));
    }
}
