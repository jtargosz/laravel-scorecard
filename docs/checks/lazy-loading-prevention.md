# lazy-loading-prevention

**Lazy loading is reported during development**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | suggestion | always | very-high |

## Why it matters

Model::preventLazyLoading() turns every lazy-loaded relation into an exception while you develop, so N+1 queries show up before they slow down production pages.

## How to fix it

1. In AppServiceProvider::boot() add `Model::preventLazyLoading(! $this->app->isProduction());`, or `Model::shouldBeStrict(! $this->app->isProduction());` for the stricter mode.
2. Keep it off in production, where a lazy load would throw an exception for the user.

## Check the fix

```bash
php artisan scorecard --only=lazy-loading-prevention
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore lazy-loading-prevention: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore lazy-loading-prevention: <reason> --}}`.
- Whole files: add `['check' => 'lazy-loading-prevention', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'lazy-loading-prevention'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
