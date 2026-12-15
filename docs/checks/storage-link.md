# storage-link

**Storage links exist**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Reliability | low | always | very-high |

## Why it matters

Files on the public disk, such as uploaded avatars, are served through the public/storage link. Without it every such URL returns 404.

## How to fix it

1. Run `php artisan storage:link` on every server, for example in your deploy script.

## Check the fix

```bash
php artisan scorecard --only=storage-link
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore storage-link: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore storage-link: <reason> --}}`.
- Whole files: add `['check' => 'storage-link', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'storage-link'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
