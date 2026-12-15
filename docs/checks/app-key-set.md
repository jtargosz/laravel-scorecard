# app-key-set

**Application key is set and valid**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | critical | always | very-high |

## Why it matters

Laravel encrypts cookies, sessions and encrypted casts with APP_KEY. Without a valid key encryption fails, and a missing or guessable key lets attackers read and forge encrypted data.

## How to fix it

1. Run `php artisan key:generate` to create a new key in your local .env.
2. In production, set APP_KEY in the server environment. Generate it once and keep it: a new key logs everyone out and makes existing encrypted data unreadable.

## Check the fix

```bash
php artisan scorecard --only=app-key-set
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore app-key-set: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore app-key-set: <reason> --}}`.
- Whole files: add `['check' => 'app-key-set', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'app-key-set'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
