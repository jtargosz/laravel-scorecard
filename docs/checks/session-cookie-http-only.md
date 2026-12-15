# session-cookie-http-only

**Session cookie is HttpOnly**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always | very-high |

## Why it matters

JavaScript cannot read an HttpOnly cookie, so an XSS bug cannot steal the session cookie and log in as the user.

## How to fix it

1. Set 'http_only' => true in config/session.php. On Laravel 11+ without a published config/session.php, set SESSION_HTTP_ONLY=true or remove the variable.

## Check the fix

```bash
php artisan scorecard --only=session-cookie-http-only
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore session-cookie-http-only: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore session-cookie-http-only: <reason> --}}`.
- Whole files: add `['check' => 'session-cookie-http-only', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'session-cookie-http-only'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
