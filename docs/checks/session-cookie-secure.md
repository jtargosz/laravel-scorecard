# session-cookie-secure

**Session cookie is sent over HTTPS only**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | medium | production profile | very-high |

## Why it matters

Without the Secure flag the browser also sends the session cookie over plain HTTP, where anyone on the same network can read it and take over the session.

## How to fix it

1. Set SESSION_SECURE_COOKIE=true in the production environment.
2. Serve the whole site over HTTPS and redirect HTTP to HTTPS.

## Check the fix

```bash
php artisan scorecard --only=session-cookie-secure --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore session-cookie-secure: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore session-cookie-secure: <reason> --}}`.
- Whole files: add `['check' => 'session-cookie-secure', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'session-cookie-secure'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
