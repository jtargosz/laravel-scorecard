# hashing-strength

**Password hashing is strong enough**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | medium | production profile | very-high |

## Why it matters

A low bcrypt cost or too little Argon2 memory makes leaked password hashes fast to crack. Low values are fine in tests, not in production.

## How to fix it

1. For bcrypt, set BCRYPT_ROUNDS=12 in production (10 at least). Keep low values only in phpunit.xml.
2. For Argon2, use at least 19456 KiB of memory and 2 iterations (the OWASP minimum).
3. Existing passwords get the new cost when users log in: automatically on Laravel 11+, with Hash::needsRehash() after login on older versions.

## Check the fix

```bash
php artisan scorecard --only=hashing-strength --production
```

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore hashing-strength: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore hashing-strength: <reason> --}}`.
- Whole files: add `['check' => 'hashing-strength', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'hashing-strength'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
