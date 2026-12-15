# queue-driver

**Queued work runs outside the web request**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Performance | medium | production profile | very-high |

## Why it matters

With the sync queue driver, jobs, mails and listeners marked ShouldQueue run inside the request. Users wait for them, and a failing job turns the page into an error.

## How to fix it

1. Set QUEUE_CONNECTION to database, redis or sqs in production. For database, create the jobs table first (`php artisan queue:table` on Laravel 9-10, included on Laravel 11+).
2. Run a worker with `php artisan queue:work` under a process manager such as Supervisor, or use Horizon.

## Check the fix

```bash
php artisan scorecard --only=queue-driver --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore queue-driver: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore queue-driver: <reason> --}}`.
- Whole files: add `['check' => 'queue-driver', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'queue-driver'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
