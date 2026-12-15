<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class CacheDriver extends Check
{
    /** Drivers that keep nothing between requests. */
    private const NOT_PERSISTENT = ['array', 'null'];

    public function id(): string
    {
        return 'cache-driver';
    }

    public function title(): string
    {
        return 'The cache keeps data between requests';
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
        return 'The array and null cache drivers forget everything at the end of the request, so nothing is ever served from cache, and rate limits and locks do not work across requests.';
    }

    public function fixSteps(): array
    {
        return [
            'Set the default cache store to redis, memcached, database or file: CACHE_STORE on Laravel 11+, CACHE_DRIVER on Laravel 9-10.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $store = (string) $context->config('cache.default');
        $driver = $context->config("cache.stores.{$store}.driver");

        if (! is_string($driver)) {
            return CheckResult::skipped(sprintf('The cache store "%s" is not configured.', $store));
        }

        if (in_array($driver, self::NOT_PERSISTENT, true)) {
            return CheckResult::failed(new Issue(
                sprintf('The default cache store "%s" uses the %s driver.', $store, $driver),
                configKey: 'cache.default'
            ));
        }

        return CheckResult::passed();
    }
}
