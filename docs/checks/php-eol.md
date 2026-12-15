# php-eol

**PHP still gets security fixes**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always | very-high |

## Why it matters

After the end of security fixes, vulnerabilities found in this PHP version are no longer patched. The check reads the PHP that runs the command; make sure the web server (PHP-FPM) uses the same version.

## How to fix it

1. Upgrade PHP to a supported version, see https://www.php.net/supported-versions.php, on the servers and in CI.
2. Raise the "php" requirement in composer.json to match and run `composer update`.

## Check the fix

```bash
php artisan scorecard --only=php-eol
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore php-eol: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore php-eol: <reason> --}}`.
- Whole files: add `['check' => 'php-eol', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'php-eol'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
