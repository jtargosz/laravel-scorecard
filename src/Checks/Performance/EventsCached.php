<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Illuminate\Foundation\Application as FoundationApplication;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class EventsCached extends Check
{
    public const DISCOVERY_OFF = 'Event discovery is off, so there are no discovered events to cache.';

    public function id(): string
    {
        return 'events-cached';
    }

    public function title(): string
    {
        return 'Events are cached';
    }

    public function category(): Category
    {
        return Category::Performance;
    }

    public function severity(): Severity
    {
        return Severity::Low;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'With event discovery on, Laravel scans your listeners on each request unless the event cache exists.';
    }

    public function fixSteps(): array
    {
        return [
            'Laravel 11+: `php artisan optimize` caches events too. Laravel 9-10: add `php artisan event:cache` to your deploy script.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $app = $context->app;

        if (! $app instanceof FoundationApplication) {
            return CheckResult::skipped('The application does not support event caching.');
        }

        // Without discovery the listeners come from $listen and cost nothing to read.
        if (! $context->eventDiscovery()->enabled) {
            return CheckResult::skipped(self::DISCOVERY_OFF);
        }

        return is_file($app->getCachedEventsPath())
            ? CheckResult::passed()
            : CheckResult::failed(new Issue('Events are not cached.'));
    }
}
