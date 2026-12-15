# public-sensitive-files

**No backups, dumps or debug scripts in the public directory**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always | very-high |

## Why it matters

Database dumps, backups, logs and scripts such as phpinfo.php in public/ can be downloaded or run by anyone. Bots scan for these names all the time.

## How to fix it

1. Delete the files from public/. Keep backups outside the web root, for example in storage/app or off the server.
2. If a database dump was exposed, treat the data and the passwords in it as leaked.

## Check the fix

```bash
php artisan scorecard --only=public-sensitive-files
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore public-sensitive-files: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore public-sensitive-files: <reason> --}}`.
- Whole files: add `['check' => 'public-sensitive-files', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'public-sensitive-files'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
