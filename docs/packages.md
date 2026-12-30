# Scoring a Laravel package

Laravel Scorecard can score the code of a Composer package, not only an app. The result is an honest badge for the README of the package.

## Setup

```bash
composer require --dev jtargosz/laravel-scorecard
vendor/bin/testbench scorecard --package
```

[Orchestra Testbench](https://packages.tools/testbench) is the usual dev dependency of a Laravel package, and it finds the Scorecard service provider by itself. If your package does not use Testbench yet, run `composer require --dev orchestra/testbench` first. You can also run `php artisan scorecard --package` from a Laravel app and point it at the package with `--root=path/to/package`.

The dependency audit reads the installed packages, so the package needs its `vendor` directory (`composer update`). It does not need a `composer.lock`.

If Testbench says that the command `scorecard` is not defined, your setup turns package discovery off. Add the provider to `testbench.yaml`:

```yaml
providers:
  - Jtargosz\Scorecard\ScorecardServiceProvider
```

## What is scored

Only the code you ship. The scorecard reads what the `autoload` section of `composer.json` lists (`psr-4`, `psr-0`, `classmap` and `files`), plus `config`, `database`, `routes` and `resources/views`. Without `autoload` it reads `src`. These are never scanned: `vendor`, `node_modules`, `tests`, `workbench`, `build`, `storage` and `bootstrap/cache`. `scorecard.paths` is ignored in this mode. If there is no PHP file to read, the command fails instead of giving a score.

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

Save this as `.github/workflows/scorecard.yml` and change `main` if your default branch has another name:

```yaml
name: scorecard

on:
  push:
    branches: [main]
  pull_request:

permissions:
  contents: read

jobs:
  scorecard:
    runs-on: ubuntu-latest
    permissions:
      contents: read
      security-events: write   # upload SARIF to Code Scanning
      actions: read            # needed by the SARIF upload in private repositories

    steps:
      - uses: actions/checkout@v6
        with:
          persist-credentials: false

      - uses: shivammathur/setup-php@v2
        with:
          php-version: "8.4"
          coverage: none

      - name: Install dependencies
        run: composer update --no-interaction --prefer-dist --no-progress

      # Fails the job on new high or critical issues. With a committed
      # scorecard-baseline.json, issues recorded in it do not fail the job.
      - name: Annotations
        run: vendor/bin/testbench scorecard --package --ci --format=github --fail-on=high

      - name: SARIF report and badge
        if: always()
        run: vendor/bin/testbench scorecard --package --ci --format=sarif --output=scorecard.sarif --badge-json=scorecard-badge.json

      # Code Scanning is free for public repositories. Private ones need
      # GitHub Advanced Security; without it, remove this step.
      - name: Upload to Code Scanning
        if: always()
        uses: github/codeql-action/upload-sarif@v4
        with:
          sarif_file: scorecard.sarif
          category: laravel-scorecard

      - name: Keep the badge for the publish job
        if: always() && github.event_name == 'push' && github.ref == 'refs/heads/main'
        uses: actions/upload-artifact@v7
        with:
          name: scorecard-badge
          path: scorecard-badge.json
          retention-days: 1

  # A job of its own, so the token that can push is not available to the
  # code of the dependencies.
  badge:
    needs: scorecard
    # !cancelled(): the badge must also update when --fail-on failed the job.
    if: ${{ !cancelled() && github.event_name == 'push' && github.ref == 'refs/heads/main' }}
    runs-on: ubuntu-latest
    permissions:
      contents: write          # push the badge to the scorecard branch

    steps:
      - uses: actions/download-artifact@v8
        with:
          name: scorecard-badge

      # The scorecard branch holds one commit with badge.json, replaced on
      # every push, so your default branch gets no commits.
      - name: Publish the badge
        continue-on-error: true
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          mkdir "$RUNNER_TEMP/badge"
          cp scorecard-badge.json "$RUNNER_TEMP/badge/badge.json"
          cd "$RUNNER_TEMP/badge"
          git init -q -b scorecard
          git add badge.json
          git -c user.name="github-actions[bot]" -c user.email="41898282+github-actions[bot]@users.noreply.github.com" \
            commit -q -m "Laravel Scorecard badge"
          git push -q -f "https://x-access-token:${GH_TOKEN}@github.com/${GITHUB_REPOSITORY}.git" scorecard
```

Then add the badge to your README, with your owner and repository name:

```markdown
[![Laravel Scorecard](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/OWNER/REPOSITORY/scorecard/badge.json)](https://github.com/jtargosz/laravel-scorecard)
```

The first job runs the code of your dependencies, so its token cannot push. The second job publishes the badge.

The badge reads "laravel scorecard (package)", so nobody mistakes it for the score of an app. It shows a new score about five minutes after the push, because GitHub and Shields cache the file.

[The guide for apps](ci/github-actions.md#choices-in-this-workflow) explains the choices in this workflow. Shields.io cannot read a private repository. There, commit an SVG badge made with `--badge` instead, as in [Badge in a private repository](ci/github-actions.md#badge-in-a-private-repository). The job that commits it needs `contents: write` and the default `persist-credentials` of the checkout.

## What the badge says

It says that automated checks of the code found no known patterns of these ten kinds, and that the dependencies you require have no published advisory. It does not say that the package is secure, tested or maintained.

Some checks guess. A finding can be a false positive, for example a `dump()` method of a debugging tool or an `exec()` call with a value you have already escaped. Silence such a finding with a `scorecard-ignore` comment that says why, so the reason stays in the code.
