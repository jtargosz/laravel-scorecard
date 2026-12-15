# no-dev-dependencies

**Dev dependencies are not installed**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | medium | production profile | very-high |

## Why it matters

Dev packages such as test tools and debuggers make the autoloader bigger, register extra service providers and add code that was never meant to run on a server.

## How to fix it

1. Deploy with `composer install --no-dev --optimize-autoloader`.
2. If a package is needed in production, move it from require-dev to require.

## Check the fix

```bash
php artisan scorecard --only=no-dev-dependencies --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore no-dev-dependencies: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore no-dev-dependencies: <reason> --}}`.
- Whole files: add `['check' => 'no-dev-dependencies', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'no-dev-dependencies'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
