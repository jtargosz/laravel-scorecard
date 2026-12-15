# routes-cached

**Routes are cached**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | medium | production profile | very-high |

## Why it matters

Without the route cache Laravel loads and registers every route file on each request. With the cache it reads one prepared file.

## How to fix it

1. Run `php artisan route:cache` (or `php artisan optimize`) in your deploy script.
2. Run it again on every deploy, a stale route cache serves old routes.

## Check the fix

```bash
php artisan scorecard --only=routes-cached --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore routes-cached: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore routes-cached: <reason> --}}`.
- Whole files: add `['check' => 'routes-cached', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'routes-cached'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
