# debug-mode-off

**Debug mode is off**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | critical | production profile | very-high |

## Why it matters

With APP_DEBUG on, error pages show stack traces, SQL queries and environment variables, including passwords and keys, to anyone who triggers an error.

## How to fix it

1. Set APP_DEBUG=false in the production environment: the server .env file or the environment variables of your host. Do not edit config/app.php.
2. If the config is cached, run `php artisan config:cache` again so the new value is used.

## Check the fix

```bash
php artisan scorecard --only=debug-mode-off --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore debug-mode-off: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore debug-mode-off: <reason> --}}`.
- Whole files: add `['check' => 'debug-mode-off', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'debug-mode-off'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
