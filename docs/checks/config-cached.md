# config-cached

**Configuration is cached**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | medium | production profile | very-high |

## Why it matters

Without the config cache Laravel reads and merges every file in config/ and the .env file on each request.

## How to fix it

1. Run `php artisan config:cache` (or `php artisan optimize`) in your deploy script, after the code and .env are in place.
2. Call env() only inside config/ files. Once the config is cached, env() returns null everywhere else.

## Check the fix

```bash
php artisan scorecard --only=config-cached --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore config-cached: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore config-cached: <reason> --}}`.
- Whole files: add `['check' => 'config-cached', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'config-cached'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
