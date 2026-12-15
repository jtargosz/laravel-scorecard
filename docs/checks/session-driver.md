# session-driver

**Sessions are stored between requests**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | high | production profile | very-high |

## Why it matters

The array session driver forgets the session at the end of each request. Users are logged out right after logging in and every form fails with a 419 error.

## How to fix it

1. Set SESSION_DRIVER to file, database, redis or cookie in the production environment.

## Check the fix

```bash
php artisan scorecard --only=session-driver --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore session-driver: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore session-driver: <reason> --}}`.
- Whole files: add `['check' => 'session-driver', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'session-driver'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
