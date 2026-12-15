<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class CachePrefix extends Check
{
    /**
     * What Laravel derives from APP_NAME=Laravel: Laravel 9-11 build
     * "laravel_cache_", Laravel 12+ Str::slug(APP_NAME).'-cache-'.
     */
    private const DEFAULT_CACHE_PREFIXES = ['', 'laravel_cache', 'laravel_cache_', 'laravel_cache:', 'laravel-cache', 'laravel-cache-'];

    private const DEFAULT_REDIS_PREFIXES = ['', 'laravel_database_', 'laravel-database-'];

    public function id(): string
    {
        return 'cache-prefix';
    }

    public function title(): string
    {
        return 'Cache keys have a prefix unique to the app';
    }

    public function category(): Category
    {
        return Category::Reliability;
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
        return 'Apps that share a Redis or Memcached server and keep the default prefix read and overwrite each other\'s cache keys, and `cache:clear` in one app clears the other.';
    }

    public function fixSteps(): array
    {
        return [
            'Set APP_NAME to the name of your app, or set CACHE_PREFIX to a value unique to this app and environment.',
            'For Redis, a unique REDIS_PREFIX works too.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $store = (string) $context->config('cache.default');
        $driver = $context->config("cache.stores.{$store}.driver");

        if ($driver !== 'redis' && $driver !== 'memcached') {
            return CheckResult::skipped('The cache does not use Redis or Memcached.');
        }

        $prefix = (string) ($context->config("cache.stores.{$store}.prefix") ?? $context->config('cache.prefix', ''));

        if (! in_array(strtolower($prefix), self::DEFAULT_CACHE_PREFIXES, true)) {
            return CheckResult::passed();
        }

        // Redis keys also start with the connection prefix, which may be unique.
        if ($driver === 'redis') {
            $redisPrefix = (string) $context->config('database.redis.options.prefix', '');

            if (! in_array(strtolower($redisPrefix), self::DEFAULT_REDIS_PREFIXES, true)) {
                return CheckResult::passed();
            }
        }

        return CheckResult::failed(new Issue(
            $prefix === ''
                ? sprintf('The %s cache has no key prefix.', $driver)
                : sprintf('The %s cache uses the default key prefix "%s".', $driver, $prefix),
            configKey: 'cache.prefix'
        ));
    }
}
