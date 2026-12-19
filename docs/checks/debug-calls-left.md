# debug-calls-left

**No debug calls are left in the code**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | medium | always, also in package mode | very-high |

## Why it matters

dd() stops the request and dump() prints variables into the page. Left in the code, they break pages and show internal data to users.

## How to fix it

1. Delete the call. To keep the information, log it with Log::debug() instead.

## Check the fix

```bash
php artisan scorecard --only=debug-calls-left
```

## Known false positives

- A dump() or dd() method of another object, for example a value object with its own dump(). Calls on $this are already skipped.
- Debug code on purpose, such as an internal diagnostics page. Silence it with a scorecard-ignore comment that says why.

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore debug-calls-left: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore debug-calls-left: <reason> --}}`.
- Whole files: add `['check' => 'debug-calls-left', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'debug-calls-left'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
