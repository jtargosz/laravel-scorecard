# unguarded-mass-assignment

**Mass assignment protection is not switched off for user input**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always, also in package mode | high |

## Why it matters

forceFill(), forceCreate() and Model::unguard() skip $fillable and $guarded. Combined with request data, users can write any column, for example make themselves an admin.

## How to fix it

1. Use fill() or create() with validated fields instead: `$user->fill($request->validated())`.
2. Keep forceFill() for values your code sets itself, such as `forceFill(['email_verified_at' => now()])`.
3. Remove Model::unguard() from application code. In seeders, wrap the code in Model::unguarded(fn () => ...).

## Check the fix

```bash
php artisan scorecard --only=unguarded-mass-assignment
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore unguarded-mass-assignment: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore unguarded-mass-assignment: <reason> --}}`.
- Whole files: add `['check' => 'unguarded-mass-assignment', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'unguarded-mass-assignment'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
