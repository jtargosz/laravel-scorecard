# session-same-site

**Session cookie has a SameSite policy**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | low | always | very-high |

## Why it matters

With SameSite=Lax browsers do not send the session cookie with most requests from other websites, a second layer of protection against CSRF. Without a value browsers apply different defaults.

## How to fix it

1. Set 'same_site' => 'lax' in config/session.php, or SESSION_SAME_SITE=lax. Use strict only if no link from another site needs a logged-in user, and none only together with SESSION_SECURE_COOKIE=true.

## Check the fix

```bash
php artisan scorecard --only=session-same-site
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore session-same-site: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore session-same-site: <reason> --}}`.
- Whole files: add `['check' => 'session-same-site', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'session-same-site'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
