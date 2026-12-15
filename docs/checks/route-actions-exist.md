# route-actions-exist

**Every route points to an existing controller method**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | high | always | very-high |

## Why it matters

A route whose controller class or method does not exist fails with a 500 error for every visitor. It usually remains after a rename or a deleted controller.

## How to fix it

1. Point the route to the right controller and method, or delete the route.
2. For Route::resource() and Route::apiResource(), register only the methods the controller has: `->only(['index', 'show', 'update'])`.
3. Run `php artisan route:clear` if the routes are cached, then cache them again after the fix.

## Check the fix

```bash
php artisan scorecard --only=route-actions-exist
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore route-actions-exist: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore route-actions-exist: <reason> --}}`.
- Whole files: add `['check' => 'route-actions-exist', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'route-actions-exist'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
