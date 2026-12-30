# Changelog

All notable changes to this project are documented here. The project follows [Semantic Versioning](https://semver.org). The score model and the JSON report have their own versions (`scoreModel` and `schemaVersion` in the report); a change to either is listed here.

## [Unreleased]

- The workflow in `docs/packages.md` publishes the badge from a separate job, so the token that can push is not available to the code of the dependencies. If you copied the 0.3.0 workflow, replace it.

## [0.3.0] - 2026-12-30

- Package profile: `--package` (and `--root=<dir>`) scores the code of a Composer package. It runs the 10 checks that do not need a running app, skips the others with a note, and leaves a category without checks as n/a. See `docs/packages.md`.
- In package mode the dependency audit uses the installed packages without dev dependencies, and reports only advisories of packages in `require`.
- The badge of a package is labelled "laravel scorecard (package)". The JSON report has `profile: "package"` (schema version stays 1).
- In package mode, reports suggest `vendor/bin/testbench scorecard --package` commands, or `php artisan scorecard --package --root=…` when run from another directory.
- `env-call-outside-config` in package mode accepts a `config/` directory anywhere in the package, for example `src/config`.
- A single `.php` file listed in `scorecard.paths` is now scanned. Before, it was skipped without a word.

## [0.2.1] - 2026-12-18

- HTML report: links in check metadata are found before escaping, so a link next to quotes or brackets keeps a valid address and the report stays well-formed.
- HTML report: the noncharacters U+FFFE and U+FFFF become U+FFFD, a check without fix steps has no empty list, and screen readers read each score once.
- The GitHub Actions guide uploads the HTML report only in private repositories, because in a public one every signed-in GitHub user can download artifacts.
- Screenshots and GIFs in `docs/images` are no longer part of the installed package.

## [0.2.0] - 2026-12-18

- `--format=html`: a single-file report to open in a browser, with the scores, failed checks with their issues, code and fix steps, and the checks that passed or were skipped. No scripts; its Content-Security-Policy allows only its own stylesheet.
- The GitHub Actions guide uploads the HTML report as an artifact of each run.
- The comparison with Enlightn and ShieldCI in the README is updated: Enlightn's repository was archived on 1 January 2026.

## [0.1.0] - 2026-12-16

First release.

- `php artisan scorecard` with 40 checks for security, performance and reliability, scores from 0 to 100 per category and overall (score model 1).
- Development and production profiles.
- Output formats: console, `json` (schema version 1), `agent` (Markdown fix plan), `sarif` (SARIF 2.1.0) and `github` (workflow annotations), plus `--badge` for an SVG badge and `--badge-json` for a shields.io endpoint badge.
- `--only`, `--except`, `--fail-under`, `--fail-on`, `--ci`, `--offline`, `--composer`.
- `php artisan scorecard:baseline` and baseline support for existing projects.
- `scorecard-ignore` comments and ignore rules in `config/scorecard.php`, each with a required reason.
- Laravel Boost guideline and skill; MCP server with `run_scorecard`, `run_check` and `explain_check` on Laravel 12.41+ with laravel/mcp.
- Laravel 9.52+, 10.48+, 11, 12 and 13; PHP 8.1 to 8.6; nikic/php-parser 4 and 5.
