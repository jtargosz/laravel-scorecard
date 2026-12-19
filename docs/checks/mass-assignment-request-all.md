# mass-assignment-request-all

**Models are filled with validated fields only**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | medium | always, also in package mode | high |

## Why it matters

With $request->all() every field a user sends reaches the model. If a column such as is_admin or role is fillable, or the model has an empty $guarded, users can set it themselves.

## How to fix it

1. Validate the input and pass only the validated fields: `User::create($request->validated())` with a Form Request, or `$request->validate([...])`.
2. Or list the fields you accept: `$request->only(['name', 'email'])`.

## Check the fix

```bash
php artisan scorecard --only=mass-assignment-request-all
```

## Known false positives

- A model whose $fillable lists only safe columns. It is still reported, because adding a column to $fillable later would open it.
- A create() or update() method of your own class with the same name as the Eloquent one.

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore mass-assignment-request-all: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore mass-assignment-request-all: <reason> --}}`.
- Whole files: add `['check' => 'mass-assignment-request-all', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'mass-assignment-request-all'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
