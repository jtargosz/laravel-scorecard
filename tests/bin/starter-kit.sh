#!/bin/sh
# Creates an app from one of Laravel's starter kits, the way `laravel new`
# does, adds this package from the working copy and checks that the
# development report scores 100 with nothing failed.
#
# Usage: sh tests/bin/starter-kit.sh <composer-package>
#   sh tests/bin/starter-kit.sh laravel/livewire-starter-kit
# Needs the package dev dependencies installed (composer update in the package).
set -eu

KIT="${1:?Usage: sh tests/bin/starter-kit.sh <composer-package>}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${SKELETON_DIR:-/tmp/scorecard-$(basename "$KIT")}"

rm -rf "$DIR"

# The kit's own scripts copy .env, generate the key and migrate SQLite.
composer create-project "$KIT" "$DIR" --prefer-dist --no-interaction --no-progress --quiet

cd "$DIR"

composer config repositories.scorecard '{"type": "path", "url": "'"$PKG"'", "options": {"symlink": true}}'
composer require --dev "jtargosz/laravel-scorecard:*@dev" --no-interaction --no-progress --quiet

php artisan scorecard --offline
php artisan scorecard --format=json --offline --except=framework-eol,php-eol --output=scorecard.json
php "$PKG/tests/bin/check-skeleton-report.php" scorecard.json
