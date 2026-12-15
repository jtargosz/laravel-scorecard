<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Illuminate\Contracts\Foundation\CachesRoutes;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class RoutesCached extends Check
{
    public function id(): string
    {
        return 'routes-cached';
    }

    public function title(): string
    {
        return 'Routes are cached';
    }

    public function category(): Category
    {
        return Category::Performance;
    }

    public function severity(): Severity
    {
        return Severity::Medium;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'Without the route cache Laravel loads and registers every route file on each request. With the cache it reads one prepared file.';
    }

    public function fixSteps(): array
    {
        return [
            'Run `php artisan route:cache` (or `php artisan optimize`) in your deploy script.',
            'Run it again on every deploy, a stale route cache serves old routes.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $app = $context->app;

        if (! $app instanceof CachesRoutes || ! method_exists($app, 'getCachedRoutesPath')) {
            return CheckResult::skipped('The application does not support route caching.');
        }

        // The file, not routesAreCached(), which may be remembered for the process.
        return is_file($app->getCachedRoutesPath())
            ? CheckResult::passed()
            : CheckResult::failed(new Issue('Routes are not cached.'));
    }
}
