# unsafe-unserialize

**unserialize() limits which classes it creates**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | medium | always, also in package mode | high |

## Why it matters

unserialize() can create objects of any class. With data an attacker controls, magic methods such as __destruct() of those classes can be chained to run code on the server.

## How to fix it

1. Store the data as JSON and read it with json_decode().
2. If you need unserialize(), list the classes it may create: `unserialize($data, ['allowed_classes' => [Cart::class]])`, or `['allowed_classes' => false]` for plain arrays.

## Check the fix

```bash
php artisan scorecard --only=unsafe-unserialize
```

## Known false positives

- Data the app wrote itself and stores where users cannot change it, such as a cache entry. Limiting allowed_classes still costs nothing.

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore unsafe-unserialize: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore unsafe-unserialize: <reason> --}}`.
- Whole files: add `['check' => 'unsafe-unserialize', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'unsafe-unserialize'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
