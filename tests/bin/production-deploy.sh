#!/bin/sh
# Follows the fix plan of a fresh skeleton the way a deploy script would and
# checks that performance reaches 100 in the production profile.
#
# Usage: sh tests/bin/production-deploy.sh <laravel-major>
set -eu

MAJOR="${1:?Usage: sh tests/bin/production-deploy.sh <laravel-major>}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${SKELETON_DIR:-/tmp/scorecard-deploy-$MAJOR}"

rm -rf "$DIR"
COMPOSER_NO_BLOCKING=1 COMPOSER_NO_SECURITY_BLOCKING=1 \
    composer create-project "laravel/laravel:^$MAJOR.0" "$DIR" \
    --prefer-dist --no-interaction --no-progress --quiet
cd "$DIR"

# Installed without --dev, so the command stays after `composer install --no-dev`.
composer config repositories.scorecard '{"type": "path", "url": "'"$PKG"'", "options": {"symlink": true}}'
composer require "jtargosz/laravel-scorecard:*@dev" --no-interaction --no-progress --quiet

echo "### Before"
php artisan scorecard --production --offline || true

echo "### Deploy: LOG_LEVEL=warning, composer install --no-dev -o, php artisan optimize"
sed -i 's/^LOG_LEVEL=.*/LOG_LEVEL=warning/' .env
COMPOSER_NO_BLOCKING=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
php artisan optimize
# Laravel 9 and 10 do not cache events in optimize. Their skeletons also turn
# event discovery off, so events-cached is skipped there; the command still
# does what a deploy script would.
php artisan event:cache

echo "### After"
php artisan scorecard --production --offline || true
php artisan scorecard --production --format=json --offline --except=framework-eol,php-eol --output=scorecard-deployed.json
php "$PKG/tests/bin/check-skeleton-report.php" scorecard-deployed.json \
    --expect-failed=debug-mode-off --expect-score=performance:100
