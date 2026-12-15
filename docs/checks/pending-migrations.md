# pending-migrations

**All migrations have run**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | medium | always, needs a database (skipped with --ci) | very-high |

## Why it matters

Code that expects a table or column which a pending migration adds fails with database errors until the migration runs.

## How to fix it

1. Run `php artisan migrate --force` in your deploy script, after installing the code.
2. Locally, run `php artisan migrate`.

## Check the fix

```bash
php artisan scorecard --only=pending-migrations
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore pending-migrations: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore pending-migrations: <reason> --}}`.
- Whole files: add `['check' => 'pending-migrations', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'pending-migrations'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
