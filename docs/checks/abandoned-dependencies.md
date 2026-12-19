# abandoned-dependencies

**No required package is abandoned**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | low | always, also in package mode, needs the network (skipped with --offline) | very-high |

## Why it matters

An abandoned package gets no more fixes or support for new Laravel and PHP versions, so it ends up blocking upgrades and leaving bugs and vulnerabilities open.

## How to fix it

1. Replace each package with the suggested replacement, or with a maintained alternative, and remove it with `composer remove vendor/package`.

## Check the fix

```bash
php artisan scorecard --only=abandoned-dependencies
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore abandoned-dependencies: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore abandoned-dependencies: <reason> --}}`.
- Whole files: add `['check' => 'abandoned-dependencies', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'abandoned-dependencies'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
