# framework-eol

**Laravel still gets security fixes**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always | very-high |

## Why it matters

After the end of security fixes, vulnerabilities found in this Laravel version stay open. Security advisories then list them with no patched release.

## How to fix it

1. Upgrade one major version at a time with the official guide of the next version, for example https://laravel.com/docs/12.x/upgrade from Laravel 11 to 12. The issue links to the guide for your version.
2. Run your tests and `php artisan scorecard` after each step.

## Check the fix

```bash
php artisan scorecard --only=framework-eol
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore framework-eol: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore framework-eol: <reason> --}}`.
- Whole files: add `['check' => 'framework-eol', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'framework-eol'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
