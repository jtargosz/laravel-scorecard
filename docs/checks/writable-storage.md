# writable-storage

**Storage and cache directories are writable**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | high | always | very-high |

## Why it matters

Laravel writes compiled views, the framework cache, sessions and logs to these directories. If it cannot, pages fail with 500 errors.

## How to fix it

1. Create the missing directories: storage/framework/cache, storage/framework/sessions, storage/framework/views, storage/logs and bootstrap/cache.
2. Give the web server user write access, for example `chown -R www-data:www-data storage bootstrap/cache` and `chmod -R ug+rwX storage bootstrap/cache`.
3. If the config is cached, run `php artisan config:cache` again afterwards: Laravel resolves the compiled view path when it builds the config, and a cache built before storage/framework/views existed leaves the path empty.

## Check the fix

```bash
php artisan scorecard --only=writable-storage
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore writable-storage: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore writable-storage: <reason> --}}`.
- Whole files: add `['check' => 'writable-storage', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'writable-storage'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
