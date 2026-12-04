<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Illuminate\Contracts\Foundation\CachesConfiguration;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class ConfigCached extends Check
{
    public function id(): string
    {
        return 'config-cached';
    }

    public function title(): string
    {
        return 'Configuration is cached';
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
        return 'Without the config cache Laravel reads and merges every file in config/ and the .env file on each request.';
    }

    public function fixSteps(): array
    {
        return [
            'Run `php artisan config:cache` (or `php artisan optimize`) in your deploy script, after the code and .env are in place.',
            'Call env() only inside config/ files. Once the config is cached, env() returns null everywhere else.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $app = $context->app;

        if (! $app instanceof CachesConfiguration) {
            return CheckResult::skipped('The application does not support configuration caching.');
        }

        // Read the file instead of configurationIsCached(), which newer
        // Laravel versions remember for the lifetime of the process.
        if (is_file($app->getCachedConfigPath())) {
            return CheckResult::passed();
        }

        return CheckResult::failed(new Issue('Configuration is not cached.'));
    }
}
