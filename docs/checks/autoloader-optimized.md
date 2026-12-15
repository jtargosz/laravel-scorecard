# autoloader-optimized

**Composer autoloader is optimized**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | medium | production profile | very-high |

## Why it matters

An optimized autoloader finds each class in one prepared map. Without it Composer checks the file system for every class it loads.

## How to fix it

1. Deploy with `composer install --no-dev --optimize-autoloader`, or run `composer dump-autoload --optimize` after installing.

## Check the fix

```bash
php artisan scorecard --only=autoloader-optimized --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore autoloader-optimized: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore autoloader-optimized: <reason> --}}`.
- Whole files: add `['check' => 'autoloader-optimized', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'autoloader-optimized'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
