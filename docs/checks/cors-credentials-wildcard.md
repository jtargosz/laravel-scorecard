# cors-credentials-wildcard

**CORS does not allow credentials from any origin**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always | very-high |

## Why it matters

With supports_credentials on and a wildcard origin, Laravel sends back any Origin header as allowed. Any website can then send requests with your users' cookies and read the responses.

## How to fix it

1. List the exact frontend origins in allowed_origins in config/cors.php, for example [env('FRONTEND_URL')]. On Laravel 11+ publish the file first with `php artisan config:publish cors`.
2. Or set supports_credentials to false if no frontend on another origin needs cookies.

## Check the fix

```bash
php artisan scorecard --only=cors-credentials-wildcard
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore cors-credentials-wildcard: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore cors-credentials-wildcard: <reason> --}}`.
- Whole files: add `['check' => 'cors-credentials-wildcard', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'cors-credentials-wildcard'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
