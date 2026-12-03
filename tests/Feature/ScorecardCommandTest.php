<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Tests\TestCase;

class ScorecardCommandTest extends TestCase
{
    public function test_it_prints_the_header_and_succeeds(): void
    {
        $exitCode = Artisan::call('scorecard');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Laravel Scorecard', $output);
        $this->assertStringContainsString('Laravel '.$this->app->version(), $output);
        $this->assertStringContainsString('PHP '.PHP_VERSION, $output);
    }

    public function test_config_is_merged(): void
    {
        $this->assertSame(['production'], config('scorecard.production_environments'));
    }
}
