# events-cached

**Events are cached**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | low | production profile | very-high |

## Why it matters

With event discovery on, Laravel scans your listeners on each request unless the event cache exists.

## How to fix it

1. Laravel 11+: `php artisan optimize` caches events too. Laravel 9-10: add `php artisan event:cache` to your deploy script.

## Check the fix

```bash
php artisan scorecard --only=events-cached --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore events-cached: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore events-cached: <reason> --}}`.
- Whole files: add `['check' => 'events-cached', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'events-cached'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
