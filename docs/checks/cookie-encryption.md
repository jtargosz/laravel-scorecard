# cookie-encryption

**Cookies are encrypted**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always | very-high |

## Why it matters

EncryptCookies encrypts and signs the cookies your app sets. Without it users can read and change cookie values that your app trusts.

## How to fix it

1. Laravel 11+: in bootstrap/app.php, stop removing EncryptCookies from the web group. To leave single cookies unencrypted use $middleware->encryptCookies(except: [...]).
2. Laravel 9-10: add \App\Http\Middleware\EncryptCookies::class as the first middleware of the web group in app/Http/Kernel.php.

## Check the fix

```bash
php artisan scorecard --only=cookie-encryption
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore cookie-encryption: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore cookie-encryption: <reason> --}}`.
- Whole files: add `['check' => 'cookie-encryption', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'cookie-encryption'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
