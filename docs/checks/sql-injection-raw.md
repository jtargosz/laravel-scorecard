# sql-injection-raw

**Raw SQL takes values as bindings**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always, also in package mode | medium |

## Why it matters

Raw SQL methods send their first argument to the database unchanged. A value pasted into that string can change the query, letting an attacker read or delete any data.

## How to fix it

1. Replace each value in the SQL with ? and pass the values as bindings: `whereRaw('price > ?', [$price])`, `DB::select('select * from users where email = ?', [$email])`.
2. Column names and sort directions cannot be bindings. Check them against a fixed list first, for example with in_array($column, [...], true). The check cannot see that list, so the issue stays until someone on the team silences it with a scorecard-ignore comment.

## Check the fix

```bash
php artisan scorecard --only=sql-injection-raw
```

## Known false positives

- A column name or sort direction that the code checks against a fixed list before it goes into the SQL. The check does not follow that list.
- A value built from constants or config only, if it reaches the SQL through concatenation with a variable.

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore sql-injection-raw: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore sql-injection-raw: <reason> --}}`.
- Whole files: add `['check' => 'sql-injection-raw', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'sql-injection-raw'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
