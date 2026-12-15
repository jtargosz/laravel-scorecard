<?php

namespace Jtargosz\Scorecard\Tests;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Route;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Dependencies\SupportPolicy;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\ScorecardServiceProvider;
use Jtargosz\Scorecard\Tests\Fixtures\LegacyKernel;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app)
    {
        // laravel/mcp is installed only in the Laravel 12+ test runs.
        $mcp = 'Laravel\Mcp\Server\McpServiceProvider';

        return class_exists($mcp) ? [$mcp, ScorecardServiceProvider::class] : [ScorecardServiceProvider::class];
    }

    /**
     * A fresh Laravel app always has a key, Testbench does not.
     *
     * @param  Application  $app
     */
    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('t', 32)));

        // Scores must not depend on today's date or on the PHP and Laravel
        // of the test run. Versions missing from the data count as supported.
        $app->instance(SupportPolicy::class, new SupportPolicy(['verified_at' => 'tests', 'laravel' => [], 'php' => []]));

        // The code checks scan Testbench's skeleton. Its bootstrap/app.php
        // calls Env::get() in Testbench 8.13 and 9.0, the lowest versions in
        // CI, so env-call-outside-config would fail only there.
        $app['config']->set('scorecard.exclude', [...Context::DEFAULT_EXCLUDE, 'bootstrap/app.php']);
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

    /**
     * Adds a route in the web middleware group, which starts a session.
     */
    protected function addWebRoute(string $uri = '/form'): Route
    {
        return $this->app['router']->middleware('web')->post($uri, fn () => 'ok');
    }

    /**
     * Swaps the HTTP kernel for one in the Laravel 9 and 10 style.
     *
     * @param  array<string, array<int, mixed>>|null  $groups
     */
    protected function useLegacyKernel(?array $groups = null): LegacyKernel
    {
        $kernel = new LegacyKernel($this->app, $this->app['router']);

        if ($groups !== null) {
            $kernel->useGroups($groups);
        }

        $this->app->instance(HttpKernel::class, $kernel);

        return $kernel;
    }

    /**
     * An empty directory that is deleted after the test.
     */
    protected function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'scorecard-'.bin2hex(random_bytes(6));
        mkdir($directory, 0775, true);

        $this->beforeApplicationDestroyed(static fn () => (new Filesystem)->deleteDirectory($directory));

        return $directory;
    }
}
