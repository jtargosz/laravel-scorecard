# queue-retry-after

**Queue jobs time out before they are retried**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | medium | always | very-high |

## Why it matters

When a worker timeout is not shorter than retry_after, a slow job is handed to a second worker while the first one still runs it. The job runs twice, for example charging a customer twice.

## How to fix it

1. Keep retry_after of each queue connection in config/queue.php a few seconds above the longest timeout of its Horizon supervisors, for example timeout 60 and retry_after 90.

## Check the fix

```bash
php artisan scorecard --only=queue-retry-after
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore queue-retry-after: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore queue-retry-after: <reason> --}}`.
- Whole files: add `['check' => 'queue-retry-after', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'queue-retry-after'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
