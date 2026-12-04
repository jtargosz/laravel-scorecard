<?php

namespace Jtargosz\Scorecard\Tests;

use Illuminate\Foundation\Application;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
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

    /**
     * A fresh Laravel app always has a key, Testbench does not.
     *
     * @param  Application  $app
     */
    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('t', 32)));
    }

    protected function context(Profile $profile = Profile::Development): Context
    {
        return new Context($this->app, $profile);
    }

    /**
     * Runs a check the way the command does, so profile rules apply.
     */
    protected function runCheck(Check $check, Profile $profile = Profile::Development): CheckResult
    {
        return (new Runner)->run([$check], $this->context($profile))[0]->result;
    }
}
