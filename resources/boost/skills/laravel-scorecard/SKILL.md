---
name: laravel-scorecard
description: Raise the Laravel Scorecard score of this app by fixing its security, performance and reliability issues one at a time and checking each fix. Use when the user asks to fix scorecard issues, improve the score or the badge, or make the app safer or ready for production.
---

# Laravel Scorecard

## When to use this skill

Use it when the user asks to fix what `php artisan scorecard` reports, to raise the score or the README badge, or to make the app more secure, faster or production-ready.

## The fix loop

1. Run `php artisan scorecard --format=agent`. Add `--production` when the user cares about the live server: debug mode, caches and drivers only count in that profile. Note the scores in the first lines.
2. Take the first item. Items are ordered by how many points the fix adds to the overall score.
3. Read its Problems, Why and Fix sections. Open the file and line it names. For config issues it names the config file and the env variable: change the value in the environment the user deploys to, not in `config/*.php`, unless the fix says so.
4. Make the smallest change that fixes the cause. Follow the Fix steps; they say where Laravel 9-10 and Laravel 11+ differ.
5. Run the item's Verify command, for example `php artisan scorecard --only=sql-injection-raw`. If the check still fails, read the new message and try again. After two failed attempts, stop and tell the user what you found.
6. Run the app's tests if it has them.
7. Go back to step 1 until nothing is left or the remaining items need the user, then run the full scorecard again.

When you finish, tell the user the scores before and after and list each fix in one line.

## What needs the user

- Values that only exist on the server, such as `APP_DEBUG=false` or `SESSION_SECURE_COOKIE=true` in production. Say what to set and where; do not write production secrets anywhere.
- Upgrades of Laravel or PHP (`framework-eol`, `php-eol`) and major package upgrades (`vulnerable-dependencies`). Propose them, do not start them unasked.
- Items under "Suggestions". They do not change the score; ask first.
- Issues marked "known, in the baseline". They still lower the score but do not fail CI. Fix them only if the user wants the old issues gone too.

## Never do this without being asked

- Add `// scorecard-ignore` comments, ignore rules or `disabled` entries in `config/scorecard.php`.
- Run `php artisan scorecard:baseline`: it hides today's issues from CI.
- Print, log or commit APP_KEY, passwords, tokens or the contents of `.env`.

## Useful commands

```bash
php artisan scorecard --format=agent                 # fix plan
php artisan scorecard --format=agent --production    # include server-only checks
php artisan scorecard --only=debug-calls-left        # check one fix
php artisan scorecard --format=json --output=scorecard.json
```

The docs of each check, with known false positives, are in `vendor/jtargosz/laravel-scorecard/docs/checks/<check-id>.md`.
