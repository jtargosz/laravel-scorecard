# cache-driver

**The cache keeps data between requests**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | medium | production profile | very-high |

## Why it matters

The array and null cache drivers forget everything at the end of the request, so nothing is ever served from cache, and rate limits and locks do not work across requests.

## How to fix it

1. Set the default cache store to redis, memcached, database or file: CACHE_STORE on Laravel 11+, CACHE_DRIVER on Laravel 9-10.

## Check the fix

```bash
php artisan scorecard --only=cache-driver --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore cache-driver: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore cache-driver: <reason> --}}`.
- Whole files: add `['check' => 'cache-driver', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'cache-driver'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
