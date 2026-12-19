# env-call-outside-config

**env() is called only in config files**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | high | always, also in package mode | very-high |

## Why it matters

Once the config is cached (`php artisan config:cache`, part of every production deploy), Laravel stops loading .env and env() returns null outside config files. Code that works locally then breaks in production.

## How to fix it

1. Add the value to a config file, for example `'key' => env('SERVICE_KEY')` in config/services.php.
2. Read it with config(), for example `config('services.key')`, where env() was called.

## Check the fix

```bash
php artisan scorecard --only=env-call-outside-config
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore env-call-outside-config: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore env-call-outside-config: <reason> --}}`.
- Whole files: add `['check' => 'env-call-outside-config', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'env-call-outside-config'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
