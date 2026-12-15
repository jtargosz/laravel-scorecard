# public-secrets-exposed

**No .env or .git files in the public directory**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | critical | always | very-high |

## Why it matters

Files in public/ can be downloaded by anyone. A .env file holds the app key and the database and API passwords, and a .git directory lets anyone download the source code and its history.

## How to fix it

1. Delete the files from public/. Keep .env in the project root, one level above public/.
2. Rotate every secret that was in an exposed .env file: APP_KEY, database passwords and API tokens.
3. Block dotfiles in the web server, for example `location ~ /\.(?!well-known).* { deny all; }` in nginx.

## Check the fix

```bash
php artisan scorecard --only=public-secrets-exposed
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore public-secrets-exposed: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore public-secrets-exposed: <reason> --}}`.
- Whole files: add `['check' => 'public-secrets-exposed', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'public-secrets-exposed'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
