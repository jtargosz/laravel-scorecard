# log-level

**Production logs skip debug messages**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | low | production profile | very-high |

## Why it matters

At debug level every debug message is written to the log. That costs disk writes on each request, fills the disk and hides the errors you care about.

## How to fix it

1. Set LOG_LEVEL=warning (or info) in the production environment.

## Check the fix

```bash
php artisan scorecard --only=log-level --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore log-level: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore log-level: <reason> --}}`.
- Whole files: add `['check' => 'log-level', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'log-level'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
