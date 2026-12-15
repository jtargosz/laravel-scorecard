# cache-prefix

**Cache keys have a prefix unique to the app**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | low | production profile | very-high |

## Why it matters

Apps that share a Redis or Memcached server and keep the default prefix read and overwrite each other's cache keys, and `cache:clear` in one app clears the other.

## How to fix it

1. Set APP_NAME to the name of your app, or set CACHE_PREFIX to a value unique to this app and environment.
2. For Redis, a unique REDIS_PREFIX works too.

## Check the fix

```bash
php artisan scorecard --only=cache-prefix --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore cache-prefix: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore cache-prefix: <reason> --}}`.
- Whole files: add `['check' => 'cache-prefix', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'cache-prefix'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
