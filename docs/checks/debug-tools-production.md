# debug-tools-production

**Debug tools are off in production**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | production profile | very-high |

## Why it matters

Telescope and Debugbar record requests, queries, sessions and exceptions. In production they store data that should not be kept and slow down every request, and an enabled Debugbar shows that data to every visitor.

## How to fix it

1. Install debug tools as dev dependencies (`composer require --dev`) and deploy with `composer install --no-dev`.
2. Or turn them off in production with TELESCOPE_ENABLED=false and DEBUGBAR_ENABLED=false.

## Check the fix

```bash
php artisan scorecard --only=debug-tools-production --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore debug-tools-production: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore debug-tools-production: <reason> --}}`.
- Whole files: add `['check' => 'debug-tools-production', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'debug-tools-production'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
