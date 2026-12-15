# csrf-protection

**CSRF protection is on for web routes**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always | very-high |

## Why it matters

Without CSRF protection another website can make a logged-in user's browser submit forms to your app, for example to change their email address or password.

## How to fix it

1. Laravel 11+: in bootstrap/app.php, stop removing the CSRF middleware ($middleware->remove() or withoutMiddleware) so the web group runs it again.
2. Laravel 9-10: add \App\Http\Middleware\VerifyCsrfToken::class to the web group in app/Http/Kernel.php.
3. Exclude only the exact URLs that need it, such as payment webhooks: $except in the middleware, or $middleware->validateCsrfTokens(except: [...]) on Laravel 11+. Never exclude *.

## Check the fix

```bash
php artisan scorecard --only=csrf-protection
```

## Known false positives

- A CSRF middleware of your own that does not extend the Laravel one. Make it extend VerifyCsrfToken (Laravel 9-12) or PreventRequestForgery (Laravel 13), or disable the check.

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore csrf-protection: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore csrf-protection: <reason> --}}`.
- Whole files: add `['check' => 'csrf-protection', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'csrf-protection'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
