# Contributing

Bug reports, false positive reports and small focused pull requests are welcome. For a new check, open an issue first, so we can agree on the severity and the cases it should skip.

## Setup

You need Docker; no local PHP is required.

```bash
docker compose build

# Lowest: Laravel 9, PHP 8.1, nikic/php-parser 4
docker compose run --rm -T php81 composer update --prefer-lowest --with "orchestra/testbench:^7.0" -W
docker compose run --rm -T php81 sh docker/check.sh

# Newest: Laravel 13, PHP 8.6, plus Pint and PHPStan
docker compose run --rm -T php86 composer update -W
docker compose run --rm -T php86 sh docker/with-mcp.sh      # laravel/mcp for the MCP tests
docker compose run --rm -T php86 sh docker/check.sh full
```

End-to-end scripts on fresh `laravel/laravel` apps:

```bash
docker compose run --rm -T php81 sh tests/bin/skeleton.sh 9             # reports of a fresh app
docker compose run --rm -T php86 sh tests/bin/production-deploy.sh 13   # the production fix plan reaches 100
docker compose run --rm -T php86 sh tests/bin/agent-demo.sh 13          # Boost and the MCP server
docker compose run --rm -T apps  sh tests/bin/real-app.sh koel https://github.com/koel/koel.git
```

## Rules for checks

- **Precision first.** A fresh `laravel/laravel` app must score 100 in the development profile. Every check needs tests for passing, failing and skipped, and code checks need at least three safe cases taken from typical Laravel code. A false positive found in a real app becomes a regression fixture.
- **No secrets in output.** Messages describe a problem, never a value from `.env`, APP_KEY or a password. Config issues point to the config file and the env variable.
- **Metadata is the single source.** `title()`, `why()`, `fixSteps()`, `verify()` and `falsePositives()` feed the console, JSON, agent, SARIF output and the docs. After changing them run `composer docs`; a test fails while `docs/checks` is stale.
- **Fix steps do not tell agents to silence issues.** Say when a team may accept an issue instead.
- **Laravel 9 to 13.** Read the booted app (config, router, HTTP kernel), not skeleton files: Laravel 11+ apps have no `app/Http/Kernel.php` and often no published config.
- **PHP 8.1 syntax:** no readonly classes, DNF types, typed class constants or constants in traits.
- **No new runtime dependencies** without an issue first. PHPStan and Larastan stay out of `require`.

## Pull requests

- One change per pull request, with tests.
- Run `sh docker/check.sh full` on php86 and `sh docker/check.sh` on php81.
- Add a line to `CHANGELOG.md` under Unreleased.
