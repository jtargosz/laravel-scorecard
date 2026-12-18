# Laravel Scorecard in GitHub Actions

This workflow gives you four things:

- **Annotations in pull requests.** New issues show up on the changed lines and in the run summary. Works in every repository.
- **Code Scanning alerts.** The SARIF upload lists issues under *Security → Code scanning*. Public repositories get this for free; private ones need GitHub Advanced Security. Without it, remove the two SARIF steps.
- **A README badge** with the overall score, updated on every push to the default branch. It lives on a branch of its own, so `main` gets no commits. For private repositories, see [Badge in a private repository](#badge-in-a-private-repository).
- **An HTML report** of every run, to download from the run page and open in a browser.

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
      contents: write          # push the badge to the scorecard branch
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
        run: php artisan scorecard --ci --format=sarif --output=scorecard.sarif --badge-json=scorecard-badge.json

      - name: Upload to Code Scanning
        if: always()
        uses: github/codeql-action/upload-sarif@v4
        with:
          sarif_file: scorecard.sarif
          category: laravel-scorecard

      # always(): the badge must also update when --fail-on failed the job.
      # The scorecard branch holds one commit with badge.json, replaced on
      # every push, so it never grows and main gets no commits.
      - name: Publish the badge
        if: always() && github.event_name == 'push' && github.ref == 'refs/heads/main'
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

      # The report to open in a browser, under Artifacts on the run page.
      # Only in private repositories: in a public one anyone with a GitHub
      # account can download it.
      - name: HTML report
        if: always() && github.event.repository.private
        run: php artisan scorecard --ci --format=html --output=scorecard.html

      - name: Upload the HTML report
        if: always() && github.event.repository.private
        uses: actions/upload-artifact@v7
        with:
          path: scorecard.html
          archive: false
          retention-days: 14
```

Then add the badge to your README, with your owner and repository name. [Shields.io](https://shields.io/badges/endpoint-badge) draws it from `badge.json`:

```markdown
[![Laravel Scorecard](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/OWNER/REPOSITORY/scorecard/badge.json)](https://github.com/jtargosz/laravel-scorecard)
```

The badge shows the new score about five minutes after the push, because GitHub and Shields cache the file.

## Choices in this workflow

- **`--ci`** turns off colors and skips checks that need a database, such as `pending-migrations`. Drop it if the job has a migrated database.
- **The profile.** CI runs with `APP_ENV=local` from `.env.example`, so production-only checks (debug mode, caches, drivers) are skipped. To score your production settings, run `php artisan scorecard --production` on the server ([Scoring a production server](../../README.md#scoring-a-production-server)), or set the real production values in the job and add `--production`.
- **`composer audit`** runs once per scorecard run and needs the network. Add `--offline` if your runners have no internet access.
- **Three runs.** Each run writes one format, so annotations, SARIF and the HTML report take three steps. All are fast; the slowest part is `composer audit`, which each run repeats. Add `--offline` to the HTML step if that time matters.
- **The HTML report** is a single file without scripts. `archive: false` uploads it as is, so it opens in the browser after the download. It lists the weak spots of your app with file names and code, including issues in the baseline, which the annotations leave out. Downloading an artifact needs read access to the repository, and in a public repository every signed-in GitHub user has it. That is why the two HTML steps run only in private repositories. In a public repository, remove the condition only if you accept that anyone can download the report, and never publish it on GitHub Pages or another public site.
- **Artifact names.** With `archive: false` the artifact is named after the file. If you run the job in a matrix, write one file per job, for example `--output=scorecard-${{ matrix.php }}.html`, or the second upload fails because the name is taken.
- **Annotation limits.** GitHub shows at most 10 errors, 10 warnings and 10 notices per step. Annotations come in fix order, so the issues that cost the most points show first, and the summary annotation says how many did not fit. SARIF and `php artisan scorecard` list every issue.
- **Dependabot.** If you merge a Dependabot pull request with *Squash and merge*, Dependabot is the author of the commit on `main`. The push run then gets read-only permissions, so the SARIF upload and the badge push fail with `403: Resource not accessible by integration`. The badge step has `continue-on-error`, so the job does not fail for it, and the badge updates on the next push. To avoid the error, merge these pull requests with a merge commit, for example with auto-merge and *Create a merge commit* ([GitHub docs](https://docs.github.com/en/code-security/code-scanning/troubleshooting-code-scanning/resource-not-accessible)). Pull request runs are not affected: GitHub always accepts SARIF uploads from the `pull_request` event, also from forks.
- **Protected branches.** The badge step pushes only to the `scorecard` branch, so protection rules on `main` do not matter. A ruleset that covers every branch blocks it; exclude `scorecard` from such a ruleset.
- **Action versions.** Check the latest major versions of `actions/checkout`, `shivammathur/setup-php`, `github/codeql-action` and `actions/upload-artifact` when you copy this. `upload-artifact@v7` runs on Node 24, which older self-hosted runners do not have.

## Badge in a private repository

Shields.io cannot read files of a private repository. Write an SVG badge instead and commit it next to the README:

```yaml
      - name: SARIF report and badge
        if: always()
        run: php artisan scorecard --ci --format=sarif --output=scorecard.sarif --badge=.github/scorecard.svg

      - name: Commit the badge
        if: always() && github.event_name == 'push' && github.ref == 'refs/heads/main'
        run: |
          git config user.name "github-actions[bot]"
          git config user.email "41898282+github-actions[bot]@users.noreply.github.com"
          git add .github/scorecard.svg
          git diff --cached --quiet || git commit -m "Update Laravel Scorecard badge [skip ci]"
          git push
```

```markdown
[![Laravel Scorecard](.github/scorecard.svg)](https://github.com/jtargosz/laravel-scorecard)
```

This step commits to `main`, so it fails when `main` accepts changes only through pull requests.

## Existing projects

Record today's issues once, commit the file, and only new issues fail CI from then on:

```bash
php artisan scorecard:baseline --ci
git add scorecard-baseline.json
```

Known issues still lower the score and the badge, so the badge shows the real state. In SARIF they are marked `baselineState: unchanged`, and annotations leave them out.

## What ends up where

| | Annotations (`--format=github`) | SARIF (`--format=sarif`) | HTML report (`--format=html`) |
|---|---|---|---|
| Critical, high | error | error, with `security-severity` for security checks | failed, red |
| Medium | warning | warning | failed, orange |
| Low | notice | note | failed, orange |
| Suggestions | left out | left out | own section, not scored |
| Silenced (`scorecard-ignore`, ignore rules) | left out | left out | own section, with the reason |
| In the baseline | left out | `baselineState: unchanged` | listed after new issues, marked "known, in the baseline" |
| Issue without a file | on the config or `.env.example` line, otherwise on the run | on the config or `.env.example` line, otherwise on `composer.json` line 1 | with the config file and env variable |
