# Laravel Scorecard: fix plan

Profile: development · security 23 · performance n/a · reliability 0 · overall 12
Laravel 13.0.0 · PHP 8.4.0 · laravel-scorecard 0.1.0

## Rules

- Fix the cause in the application code or configuration.
- Do not disable checks, add `scorecard-ignore` comments or change the baseline unless the user asks for it.
- Never print, log or commit secret values such as APP_KEY, passwords or API tokens.
- When done, run `php artisan scorecard --format=agent` again and report the score change to the user.

Fix the items in order. After each fix, run its Verify command.

## 1. [critical] app-key-set (overall +38)

Goal: Fake check app-key-set.
Why: Used in tests.

Problems:
- APP_KEY is not set. Where: `config app.key`

Fix:
1. Fix app-key-set.

Verify: `php artisan scorecard --only=app-key-set`

## 2. [medium] debug-calls-left (overall +37)

Goal: Fake check debug-calls-left.
Why: Used in tests.

Problems:
- dd() left in code. Where: `app/Http/Controllers/UserController.php:12`
  ```php
  dd($user);
  ```

Fix:
1. Fix debug-calls-left.

Verify: `php artisan scorecard --only=debug-calls-left`

Not scored: 1 production-only check. To include it, run `php artisan scorecard --format=agent --production`.

These checks crashed and were not scored. This is a bug in laravel-scorecard, not in the app. Do not try to fix it, tell the user:
- broken: RuntimeException: boom
