# vulnerable-dependencies

**No installed package has a known vulnerability**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high, critical with a critical advisory | always, also in package mode, needs the network (skipped with --offline) | very-high |

## Why it matters

These package versions have published vulnerabilities. Attackers scan for them, and the advisory often describes exactly how to exploit them.

## How to fix it

1. Run `composer update vendor/package` for each listed package, or `composer update` to update everything within your constraints.
2. If the fix needs a new major version, raise the constraint in composer.json and follow the package upgrade guide.
3. Run `composer audit` to see every advisory with links.
4. In a package, widen the constraint in composer.json so that a patched release is allowed, or raise its minimum past the vulnerable versions: a package cannot update the dependencies of its users.

## Check the fix

```bash
php artisan scorecard --only=vulnerable-dependencies
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore vulnerable-dependencies: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore vulnerable-dependencies: <reason> --}}`.
- Whole files: add `['check' => 'vulnerable-dependencies', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'vulnerable-dependencies'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
