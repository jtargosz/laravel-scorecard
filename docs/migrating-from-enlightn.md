# Moving from Enlightn

Enlightn supports Laravel up to 11. Its repository was archived on 1 January 2026 and Packagist marks it abandoned. Laravel Scorecard covers the same ground for Laravel 9 to 13, without PHPStan or Larastan.

## Swap the packages

```bash
composer remove enlightn/enlightn
composer require --dev jtargosz/laravel-scorecard
php artisan vendor:publish --tag=scorecard-config   # optional
```

Delete `config/enlightn.php` once you have moved the settings you need.

If your app uses Larastan for its own analysis, keep it: Laravel Scorecard does not depend on it, so the two never conflict.

## Commands

| Enlightn | Laravel Scorecard |
|---|---|
| `php artisan enlightn` | `php artisan scorecard` |
| `php artisan enlightn --details` | `php artisan scorecard` (details are always shown, up to 5 issues per check) or `--format=agent` for everything |
| `php artisan enlightn --ci` | `php artisan scorecard --ci` |
| `php artisan enlightn:baseline` | `php artisan scorecard:baseline` |
| Run specific analyzers by class name | `php artisan scorecard --only=csrf-protection,app-key-set` |
| `--report` to the Enlightn web UI (laravel-enlightn.com no longer loads) | `--format=html` for a report in the browser, no account; `--format=json`, `--format=sarif` for GitHub Code Scanning, `--badge` for the README |

## Running in production

Enlightn recommended one run in production because some checks depend on the environment. Laravel Scorecard does the same with the production profile: it runs when `APP_ENV` is in `production_environments`, or with `--production`. On the server, install the package without `--dev`; see [Scoring a production server](../README.md#scoring-a-production-server).

## Failing CI

Enlightn failed CI on any failed check outside its baseline. Laravel Scorecard lets you choose:

```bash
php artisan scorecard --ci --fail-on=high      # new high or critical issues
php artisan scorecard --ci --fail-under=80     # overall score below 80
```

## Settings

| What you did in config/enlightn.php | Laravel Scorecard |
|---|---|
| Exclude analyzers | `disabled` in `config/scorecard.php`, by check id |
| Exclude analyzers in CI only | `--except=...` in the CI command |
| Ignore errors in some files | `ignore` rules with a check id, a path glob and a required reason |
| Ignore one line | a `// scorecard-ignore <check-id>: <reason>` comment |
| Paths to analyze | `paths` and `exclude` |

Every ignored issue needs a reason, and the report lists it, so silenced issues stay visible.

## Checks by topic

Enlightn OSS has 67 analyzers, Laravel Scorecard 40 checks with few false positives. 16 of Enlightn's analyzers report PHPStan errors, such as undefined variables or invalid method calls; for those, run PHPStan or Larastan next to the scorecard. Topics both cover:

| Topic | Laravel Scorecard check |
|---|---|
| Debug mode in production | `debug-mode-off` |
| Application key | `app-key-set` |
| CSRF protection | `csrf-protection` |
| Cookie encryption and session cookie settings | `cookie-encryption`, `session-cookie-http-only`, `session-cookie-secure`, `session-same-site` |
| Password hashing strength | `hashing-strength` |
| Mass assignment | `mass-assignment-request-all`, `unguarded-mass-assignment` |
| SQL injection in raw queries | `sql-injection-raw` |
| Vulnerable dependencies | `vulnerable-dependencies` |
| Config, route and event caching | `config-cached`, `routes-cached`, `events-cached` |
| Autoloader optimization, dev dependencies | `autoloader-optimized`, `no-dev-dependencies` |
| Cache, session and queue drivers | `cache-driver`, `session-driver`, `queue-driver` |
| `env()` outside config | `env-call-outside-config` |
| Writable directories | `writable-storage` |
| Dead routes | `route-actions-exist` |
| Pending migrations | `pending-migrations` |
| Cache prefix, Horizon timeouts | `cache-prefix`, `queue-retry-after` |

Not covered yet: checks that send HTTP requests to the running app, such as security headers and compression, PHP ini and OPcache settings, and type checks that need PHPStan. Run PHPStan or Larastan next to the scorecard for those.

New in Laravel Scorecard: files exposed in `public/`, CORS with credentials, debug tools in production, shell command injection, `unserialize()`, unescaped Blade output, debug calls left in code, Laravel and PHP end of life, abandoned packages, and scores per category.
