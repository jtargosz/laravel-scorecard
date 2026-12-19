# Scoring a Laravel package

Laravel Scorecard can score the code of a Composer package, not only an app. The result is an honest badge for the README of the package.

## Setup

```bash
composer require --dev jtargosz/laravel-scorecard
composer update
vendor/bin/testbench scorecard --package
```

[Orchestra Testbench](https://packages.tools/testbench) is the usual dev dependency of a Laravel package, and it finds the Scorecard service provider by itself. Without Testbench, run `php artisan scorecard --package` from a Laravel app and point it at the package with `--root=path/to/package`.

`composer update` is needed because the dependency audit reads the installed packages. A package has no `composer.lock` in its repository.

## What is scored

Only the code you ship. The scorecard reads the `autoload` directories of `composer.json` (`psr-4` and `classmap`), plus `config`, `database`, `routes` and `resources/views`. Without `autoload` it reads `src`. These are never scanned: `vendor`, `node_modules`, `tests`, `workbench`, `build`, `storage` and `bootstrap/cache`. `scorecard.paths` is ignored in this mode.

Ten checks run: SQL injection with raw queries, mass assignment with `$request->all()`, unguarded models, command injection, unsafe `unserialize()`, unescaped Blade output, vulnerable dependencies, `env()` outside config, debug calls left in the code and abandoned dependencies.

The other checks need a running app (the app key, the debug mode, the config cache, routes, queues, and so on). They are skipped with a note, and a category without checks is shown as n/a. The overall score uses the categories that have a score.

Vulnerable dependencies counts only advisories of packages in your `require`, installed under your constraint. Advisories of packages that your dependencies pull in do not lower the score. Dev dependencies are left out.

## Options

| Option | Effect |
| --- | --- |
| `--package` | Scores the package in the current directory. It must contain `composer.json`. |
| `--root=<dir>` | Scores the package in another directory. Needs `--package`. |

`--package` cannot be combined with `--production`. Everything else works as for an app: `--format`, `--output`, `--badge`, `--badge-json`, `--fail-on` and the baseline (`scorecard:baseline --package`).

## Badge in the README

Use the workflow from [GitHub Actions](ci/github-actions.md), with these changes: run `composer update` instead of `composer install`, and run `vendor/bin/testbench scorecard --package --format=sarif --output=scorecard.sarif --badge-json=scorecard-badge.json`.

The badge reads "laravel scorecard (package)", so nobody mistakes it for the score of an app.

## What the badge says

It says that automated checks of the code found no known patterns of these ten kinds, and that the dependencies you require have no published advisory. It does not say that the package is secure, tested or maintained.

Some checks guess. A finding can be a false positive, for example a `dump()` method of a debugging tool or an `exec()` call with a value you have already escaped. Silence such a finding with a `scorecard-ignore` comment that says why, so the reason stays in the code.
