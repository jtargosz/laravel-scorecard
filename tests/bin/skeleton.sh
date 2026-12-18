#!/bin/sh
# Installs a fresh laravel/laravel skeleton, adds this package from the
# working copy the way a user would, and checks both JSON reports:
#   development profile: every score 100, nothing failed
#   production profile:  exactly the checks a fresh install should fail
#
# Usage: sh tests/bin/skeleton.sh <laravel-major>
# Needs the package dev dependencies installed (composer update in the package).
set -eu

MAJOR="${1:?Usage: sh tests/bin/skeleton.sh <laravel-major>}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${SKELETON_DIR:-/tmp/scorecard-skeleton-$MAJOR}"

# A fresh skeleton is not ready for production: debug is on, nothing is
# cached, dev packages are installed and LOG_LEVEL is debug. The autoloader
# passes because laravel/laravel sets "optimize-autoloader": true.
if [ "$MAJOR" -ge 11 ]; then
    EXPECTED_PRODUCTION="config-cached,debug-mode-off,events-cached,log-level,no-dev-dependencies,routes-cached"
else
    # The Laravel 9 and 10 skeletons turn event discovery off, so there is
    # nothing for the event cache to save and events-cached is skipped.
    EXPECTED_PRODUCTION="config-cached,debug-mode-off,log-level,no-dev-dependencies,routes-cached"
fi

# The JSON reports skip framework-eol and php-eol, so the expected results
# do not change as support dates pass, and --offline skips composer audit,
# whose results change whenever a new advisory is published. The console
# run uses both, to check that they work against the real world.

rm -rf "$DIR"

# Every Laravel 9 and 10 release has security advisories and Composer
# refuses to install them. Lift that block only to create the skeleton.
COMPOSER_NO_BLOCKING=1 COMPOSER_NO_SECURITY_BLOCKING=1 \
    composer create-project "laravel/laravel:^$MAJOR.0" "$DIR" \
    --prefer-dist --no-interaction --no-progress --quiet

cd "$DIR"

# Install like a user: from a path repository, without lifting any block.
composer config repositories.scorecard '{"type": "path", "url": "'"$PKG"'", "options": {"symlink": true}}'
composer require --dev "jtargosz/laravel-scorecard:*@dev" --no-interaction --no-progress --quiet

php artisan scorecard
php artisan scorecard --format=json --offline --except=framework-eol,php-eol --output=scorecard.json
php "$PKG/tests/bin/check-skeleton-report.php" scorecard.json

php artisan scorecard --production --format=sarif --offline --output=scorecard.sarif
php "$PKG/tests/bin/check-sarif.php" scorecard.sarif
php artisan scorecard --production --format=github --offline
# With framework-eol and php-eol: they are the checks with links in their fix steps.
php artisan scorecard --production --format=html --offline --output=scorecard.html
php "$PKG/tests/bin/check-html.php" scorecard.html
php artisan scorecard --badge=.github/scorecard.svg --offline

php artisan scorecard --production --offline || true
php artisan scorecard --production --format=json --offline --except=framework-eol,php-eol --output=scorecard-production.json
php "$PKG/tests/bin/check-skeleton-report.php" scorecard-production.json --expect-failed="$EXPECTED_PRODUCTION"
