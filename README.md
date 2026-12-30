# Laravel Scorecard

[![tests](https://github.com/jtargosz/laravel-scorecard/actions/workflows/tests.yml/badge.svg)](https://github.com/jtargosz/laravel-scorecard/actions/workflows/tests.yml)
[![fresh skeletons](https://github.com/jtargosz/laravel-scorecard/actions/workflows/skeletons.yml/badge.svg)](https://github.com/jtargosz/laravel-scorecard/actions/workflows/skeletons.yml)
[![Laravel Scorecard](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/jtargosz/laravel-scorecard/scorecard/badge.json)](docs/packages.md#what-the-badge-says)
[![Latest version](https://img.shields.io/packagist/v/jtargosz/laravel-scorecard)](https://packagist.org/packages/jtargosz/laravel-scorecard)
[![Total downloads](https://img.shields.io/packagist/dt/jtargosz/laravel-scorecard)](https://packagist.org/packages/jtargosz/laravel-scorecard)
[![PHP](https://img.shields.io/packagist/php-v/jtargosz/laravel-scorecard)](https://packagist.org/packages/jtargosz/laravel-scorecard)
[![License](https://img.shields.io/packagist/l/jtargosz/laravel-scorecard)](LICENSE)

Security, performance and reliability scores for your Laravel app, a README badge, and a fix plan your AI agent can act on.

```bash
composer require --dev jtargosz/laravel-scorecard
php artisan scorecard
```

![Laravel Scorecard scoring a fresh Laravel 13 app in the terminal](docs/images/scorecard-console.gif)

<details>
<summary>The same output as text</summary>

A fresh Laravel 13 app with a forgotten `dd()` in a controller, scored with `php artisan scorecard --production`:

```
  Laravel Scorecard 0.1.0
  Laravel 13.47.0 | PHP 8.6.0 | env local | profile production

  ╭─────────────╮ ╭─────────────╮ ╭─────────────╮
  │     49      │ │     45      │ │     89      │
  ╰─────────────╯ ╰─────────────╯ ╰─────────────╯
     Security       Performance     Reliability

  Overall  49 / 100

  Failed checks (7)

  ✗ critical   debug-mode-off  Debug mode is off (overall +29)
      APP_DEBUG is on. (config/app.php:42, env APP_DEBUG (.env.example:4))
      Fix: Set APP_DEBUG=false in the production environment: the server .env file or the environment variables of your host. Do not edit config/app.php.

  ✗ medium     config-cached  Configuration is cached
      Configuration is not cached.
      Fix: Run `php artisan config:cache` (or `php artisan optimize`) in your deploy script, after the code and .env are in place.

  …

  ✗ medium     debug-calls-left  No debug calls are left in the code
      dd() is left in the code. (app/Http/Controllers/OrderController.php:11)
      Fix: Delete the call. To keep the information, log it with Log::debug() instead.

  …

  40 checks: 29 passed, 7 failed, 3 skipped, 0 disabled, 0 errors, 1 suggestion
  Skipped session-cookie-secure: APP_URL does not use https, so a secure-only cookie would break logins.
  Skipped cache-prefix: The cache does not use Redis or Memcached.
  Skipped queue-retry-after: Horizon is not installed.
```

</details>

- **40 checks** for security, performance and reliability, each with the file and line, why it matters, how to fix it and a command that confirms the fix.
- **Scores from 0 to 100** per category, Lighthouse style: a failing critical check keeps the score red, a failing high check keeps it out of green.
- **Made for AI agents:** a Markdown fix plan ordered by score gain, a Laravel Boost guideline and skill, and an MCP server.
- **CI ready:** baseline for existing projects, `--fail-on`, SARIF for GitHub Code Scanning, pull request annotations and a badge that updates itself.
- **Fast enough for CI:** 16–27 seconds and 440 MB of memory on [Coolify](https://github.com/coollabsio/coolify), the slowest of the six open-source apps we tried (1,223 PHP files in `app/`), and under 15 seconds on the other five. Measured with `--offline -v` on PHP 8.4 in Docker Desktop with 4 CPUs. `composer audit` adds the time it takes to query Packagist.
- **No PHPStan or Larastan dependency**, so it installs next to any version you use. CI installs it next to Larastan 2 and 3. Works on Linux, macOS and Windows. No account, nothing leaves your machine except `composer audit`.

## Requirements

| Laravel | PHP | Notes |
|---|---|---|
| 9.52+ | 8.1+ | Laravel 9 has no security fixes since February 2024; the scorecard says so |
| 10.48+ | 8.1+ | |
| 11 | 8.2+ | |
| 12 | 8.2+ | MCP server from 12.41 with laravel/mcp |
| 13 | 8.3+ | Tested up to PHP 8.6 |

New Laravel versions are supported within 7 days of their release. CI also runs against the framework's main branch every week.

## Usage

```bash
php artisan scorecard                          # scores in the terminal
php artisan scorecard --production             # include checks that only matter on a server
php artisan scorecard --format=agent --output=scorecard.md   # fix plan for an AI agent
php artisan scorecard --format=json            # machine-readable report
php artisan scorecard --format=sarif --output=scorecard.sarif   # GitHub Code Scanning
php artisan scorecard --format=github          # annotations in GitHub Actions
php artisan scorecard --format=html --output=scorecard.html   # report to open in a browser
php artisan scorecard --badge=.github/scorecard.svg   # README badge with the overall score
php artisan scorecard --badge-json=badge.json  # the same badge as data for shields.io
php artisan scorecard --only=app-key-set       # run selected checks
php artisan scorecard --except=config-cached   # skip selected checks
php artisan scorecard --fail-under=90          # exit code 1 below 90
php artisan scorecard --fail-on=high           # exit code 1 on a new high or critical issue
php artisan scorecard --ci                     # no colors, skip checks that need a database
php artisan scorecard --offline                # skip checks that need the network (composer audit)
php artisan scorecard -v                       # also print the run time and peak memory
```

Exit codes: `0` OK, `1` score below `--fail-under` or a new issue at `--fail-on` severity, `2` invalid options or a tool error. A check that crashes is reported as an error and does not change the exit code.

The JSON report follows [`resources/schema/report-v1.schema.json`](resources/schema/report-v1.schema.json).

## HTML report

`--format=html` writes one file with the scores, every failed check with its issues, code and fix steps, and the checks that passed or were skipped. It needs no account and no network, has no scripts, and opens in any browser. In GitHub Actions of a private repository, upload it as an artifact of the run (see [docs/ci/github-actions.md](docs/ci/github-actions.md)).

![The HTML report of a fresh Laravel 13 app with a forgotten dd()](docs/images/scorecard-html.png)

The report shows where your app is weak, with file names and code, including issues in the baseline. Keep it private: in a public repository every signed-in GitHub user can download workflow artifacts, so do not upload it there, and do not publish it on GitHub Pages or any other public site.

## Profiles

The development profile runs everywhere. The production profile adds checks that only make sense on a live server: debug mode, caches, drivers, log level, dev dependencies. It is used when `APP_ENV` is in `production_environments` in `config/scorecard.php`, or with `--production`. [Run it on the server](#scoring-a-production-server), or in CI with your production settings.

## Scoring a package

If you maintain a Laravel package, `vendor/bin/testbench scorecard --package` scores its code (ten checks that do not need a running app) and can write a README badge that says "laravel scorecard (package)". See [docs/packages.md](docs/packages.md).

## Scoring a production server

The production profile is most accurate on the server itself, with the real environment and caches. The quick start installs the package with `--dev`, and `composer install --no-dev` leaves dev packages out. To run it on a server, require it without `--dev`:

```bash
composer require jtargosz/laravel-scorecard
```

On web requests the package only merges its config, and does nothing when the config is cached. Its commands and the MCP server are registered only in the console.

After each deploy, once the caches are built, run:

```bash
php artisan scorecard --production
```

If you don't want the package on your servers, run it in CI with your production values and `--production` instead. See [Choices in this workflow](docs/ci/github-actions.md#choices-in-this-workflow).

## Scores

Each category gets a score from 0 to 100 and the overall score is their average. Checks count by severity: critical 10, high 5, medium 3, low 1. A failing critical check keeps its category and the overall score at 49 or below, a failing high check at 89 or below, anything else failing at 99. A 100 means nothing failed. Suggestions never change the score, and a category without scored checks shows n/a.

## Checks

Every check is documented in [docs/checks](docs/checks/README.md): what it checks, why it matters, how to fix it on Laravel 9-10 and 11+, how to confirm the fix, and known false positives.

| Category | Examples |
|---|---|
| Security (21) | APP_KEY and debug mode, `.env` or dumps in `public/`, CSRF and cookie encryption, session cookie flags, CORS with credentials, password hashing, SQL injection in raw queries, mass assignment, shell command injection, `unserialize()`, unescaped Blade output, vulnerable packages, Laravel and PHP end of life |
| Performance (9) | config, route and event caches, optimized autoloader, dev packages, cache and queue drivers, log level |
| Reliability (10) | writable storage, routes to missing controllers, `env()` outside config, debug calls left in code, session driver, storage link, cache prefix, Horizon timeouts, pending migrations, abandoned packages |

Code checks read the PHP and Blade files in `app`, `bootstrap`, `config`, `database`, `resources/views` and `routes` once per run.

## AI agents

- **Any agent:** `php artisan scorecard --format=agent` prints a fix plan ordered by score gain. It starts with rules: fix the cause, do not silence checks, never print secrets. Each item has the problem, up to 20 issues with the file and line (issues not in the baseline first), why it matters, the fix steps and a Verify command.
- **Laravel Boost:** `php artisan boost:install` offers this package's guideline and the `laravel-scorecard` skill, which walks the agent through fix, verify, repeat.
- **The loop:** read an item, fix it, run its Verify command. Here done by hand on the same app:

  ![The fix plan, the fix and the Verify command](docs/images/scorecard-fix.gif)

- **MCP (Laravel 12.41+ with laravel/mcp):** the local server `laravel-scorecard` has three read-only tools: `run_scorecard`, `run_check` and `explain_check`. Start it with `php artisan mcp:start laravel-scorecard`.

## GitHub Actions

[docs/ci/github-actions.md](docs/ci/github-actions.md) has a workflow with pull request annotations, Code Scanning alerts, an HTML report of each run and a badge that updates itself on every push. The badge of a fresh Laravel app:

![laravel scorecard: 100](docs/images/badge-example.svg)

## Existing projects: baseline

```bash
php artisan scorecard:baseline                 # record today's issues in scorecard-baseline.json
php artisan scorecard --ci --fail-on=high      # in CI: fail only on new high or critical issues
php artisan scorecard --no-baseline            # every issue counts as new
```

Issues in the baseline still count in the score, so the score shows the real state. Commit the baseline file and run `scorecard:baseline` again when you fix old issues.

To accept an issue for good, add a comment next to the line, or an ignore rule with a reason to `config/scorecard.php`:

```php
dd($user); // scorecard-ignore debug-calls-left: shown on the support demo page
```

```php
'ignore' => [
    ['check' => 'debug-calls-left', 'path' => 'app/Support/Debug/**', 'reason' => 'debug helpers for the support team'],
],
```

Publish the config with `php artisan vendor:publish --tag=scorecard-config`.

## Compared with Enlightn and ShieldCI

Facts from each project's code, README and Packagist page, checked on 16 December 2026.

| | Laravel Scorecard | Enlightn (OSS) | ShieldCI (free) |
|---|---|---|---|
| Laravel versions | 9-13 | 9-11 (2.x) | 9-13 |
| Maintained | yes | archived on 1 January 2026, marked abandoned on Packagist | yes |
| License | MIT | LGPL-3.0 | MIT |
| Checks | 40 | 67, of which 16 report PHPStan errors | 73, of which 20 are code quality and best practices (155 with Pro) |
| Requires PHPStan and Larastan | no | yes | yes |
| Windows | yes | not supported | not stated |
| Scores | per category and overall, 0-100 | pass percentage | score with a CI threshold |
| SARIF, PR annotations, badge | yes | not in the README | not in the README |
| AI agent fix plan, Boost, MCP | yes | no | not in the README |
| Web dashboard | HTML report in the browser, no account (`--format=html`) | was on laravel-enlightn.com, which no longer loads | ShieldCI platform, with a token |

Enlightn Pro, with 131 checks, was sold on laravel-enlightn.com.

Moving from Enlightn? See [docs/migrating-from-enlightn.md](docs/migrating-from-enlightn.md).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). False positives are bugs: please [report them](https://github.com/jtargosz/laravel-scorecard/issues/new?template=false-positive.yml) with a short code sample. For security issues, see [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
