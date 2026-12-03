<?php

namespace Jtargosz\Scorecard\Tests;

use Illuminate\Foundation\Application;
use Jtargosz\Scorecard\ScorecardServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app)
    {
        return [ScorecardServiceProvider::class];
    }
}
