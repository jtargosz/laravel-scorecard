# Laravel Scorecard in GitHub Actions

This workflow gives you three things:

- **Annotations in pull requests.** New issues show up on the changed lines and in the run summary. Works in every repository.
- **Code Scanning alerts.** The SARIF upload lists issues under *Security → Code scanning*. Public repositories get this for free; private ones need GitHub Advanced Security. Without it, remove the two SARIF steps.
- **A README badge** with the overall score, updated on every push to the default branch.

Save it as `.github/workflows/scorecard.yml`:

```yaml
name: scorecard

on:
  push:
    branches: [main]
  pull_request:

jobs:
  scorecard:
    runs-on: ubuntu-latest
    permissions:
      contents: write          # commit the badge on main
      security-events: write   # upload SARIF to Code Scanning
      actions: read            # needed by the SARIF upload in private repositories

    steps:
      - uses: actions/checkout@v6

      - uses: shivammathur/setup-php@v2
        with:
          php-version: "8.4"   # the PHP version of your production servers
          coverage: none

      - name: Install dependencies
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Prepare the app
        run: |
          cp .env.example .env
          php artisan key:generate

      # Fails the job on new high or critical issues. With a committed
      # scorecard-baseline.json, issues recorded in it do not fail the job.
      - name: Annotations
        run: php artisan scorecard --ci --format=github --fail-on=high

      - name: SARIF report and badge
        if: always()
        run: php artisan scorecard --ci --format=sarif --output=scorecard.sarif --badge=.github/scorecard.svg

      - name: Upload to Code Scanning
        if: always()
        uses: github/codeql-action/upload-sarif@v4
        with:
          sarif_file: scorecard.sarif
          category: laravel-scorecard

      # always(): the badge must also update when --fail-on failed the job.
      - name: Commit the badge
        if: always() && github.event_name == 'push' && github.ref == 'refs/heads/main'
        run: |
          git config user.name "github-actions[bot]"
          git config user.email "41898282+github-actions[bot]@users.noreply.github.com"
          git add .github/scorecard.svg
          git diff --cached --quiet || git commit -m "Update Laravel Scorecard badge [skip ci]"
          git push
```

Then add the badge to your README:

```markdown
[![Laravel Scorecard](.github/scorecard.svg)](https://github.com/jtargosz/laravel-scorecard)
```

## Choices in this workflow

- **`--ci`** turns off colors and skips checks that need a database, such as `pending-migrations`. Drop it if the job has a migrated database.
- **The profile.** CI runs with `APP_ENV=local` from `.env.example`, so production-only checks (debug mode, caches, drivers) are skipped. To score your production settings, run `php artisan scorecard --production` on the server ([Scoring a production server](../../README.md#scoring-a-production-server)), or set the real production values in the job and add `--production`.
- **`composer audit`** runs once per scorecard run and needs the network. Add `--offline` if your runners have no internet access.
- **Two runs.** Each run writes one format, so annotations and SARIF take two steps. Both are fast; the slowest part is `composer audit`.
- **Annotation limits.** GitHub shows at most 10 errors, 10 warnings and 10 notices per step. Annotations come in fix order, so the issues that cost the most points show first, and the summary annotation says how many did not fit. SARIF and `php artisan scorecard` list every issue.
- **Dependabot.** If you merge a Dependabot pull request with *Squash and merge*, Dependabot is the author of the commit on `main`. The push run then gets read-only permissions, so the SARIF upload and the badge commit fail with `403: Resource not accessible by integration`. Merge these pull requests with a merge commit, for example with auto-merge and *Create a merge commit* ([GitHub docs](https://docs.github.com/en/code-security/code-scanning/troubleshooting-code-scanning/resource-not-accessible)). Pull request runs are not affected: GitHub always accepts SARIF uploads from the `pull_request` event, also from forks.
- **Protected branches.** The badge step pushes to `main`. If `main` accepts changes only through pull requests, that push fails; remove the `--badge` option and the commit step.
- **Action versions.** Check the latest major versions of `actions/checkout`, `shivammathur/setup-php` and `github/codeql-action` when you copy this.

## Existing projects

Record today's issues once, commit the file, and only new issues fail CI from then on:

```bash
php artisan scorecard:baseline --ci
git add scorecard-baseline.json
```

Known issues still lower the score and the badge, so the badge shows the real state. In SARIF they are marked `baselineState: unchanged`, and annotations leave them out.

## What ends up where

| | Annotations (`--format=github`) | SARIF (`--format=sarif`) |
|---|---|---|
| Critical, high | error | error, with `security-severity` for security checks |
| Medium | warning | warning |
| Low | notice | note |
| Suggestions | left out | left out |
| Silenced (`scorecard-ignore`, ignore rules) | left out | left out |
| In the baseline | left out | `baselineState: unchanged` |
| Issue without a file | on the config or `.env.example` line, otherwise on the run | on the config or `.env.example` line, otherwise on `composer.json` line 1 |
