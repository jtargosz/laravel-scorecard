#!/bin/sh
# Checks that the package and Larastan install and run side by side in the
# skeleton that tests/bin/skeleton.sh created: Scorecard has no PHPStan
# dependency, and its nikic/php-parser must not block Larastan's.
#
# Usage: sh tests/bin/larastan.sh <laravel-major>
set -eu

MAJOR="${1:?Usage: sh tests/bin/larastan.sh <laravel-major>}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${SKELETON_DIR:-/tmp/scorecard-skeleton-$MAJOR}"

# Larastan 3 needs Laravel 11.15 or newer, Larastan 2 covers 9 and 10.
if [ "$MAJOR" -ge 11 ]; then
    LARASTAN="^3.0"
else
    LARASTAN="^2.0"
fi

cd "$DIR"

# Laravel 9 and 10 releases have security advisories; see skeleton.sh.
COMPOSER_NO_BLOCKING=1 COMPOSER_NO_SECURITY_BLOCKING=1 \
    composer require --dev "larastan/larastan:$LARASTAN" --no-interaction --no-progress --quiet

cat > phpstan.neon <<'NEON'
includes:
    - vendor/larastan/larastan/extension.neon
parameters:
    level: 5
    paths:
        - app
NEON

vendor/bin/phpstan analyse --no-progress --memory-limit=1G
php artisan scorecard --format=json --offline --except=framework-eol,php-eol --output=scorecard-larastan.json
php "$PKG/tests/bin/check-skeleton-report.php" scorecard-larastan.json
composer show larastan/larastan | grep -E '^versions'
composer show nikic/php-parser | grep -E '^versions'
echo "Larastan $LARASTAN and Scorecard work side by side."
