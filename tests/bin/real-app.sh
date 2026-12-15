#!/bin/sh
# Installs the package into a real open source Laravel app and saves its
# reports to build/real/<name>*.json, with time and peak memory.
#
# Usage: sh tests/bin/real-app.sh <name> <git-url> [branch-or-tag]
# Run it in the "apps" container: docker compose run --rm -T apps sh tests/bin/real-app.sh ...
set -u

NAME="$1"
URL="$2"
REF="${3:-}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="/tmp/real/$NAME"
OUT="$PKG/build/real"

mkdir -p "$OUT"
rm -rf "$DIR"

# Some apps list forks as git@github.com repositories; there is no SSH key here.
git config --global url."https://github.com/".insteadOf "git@github.com:"

echo "### clone $URL ${REF}"
if [ -n "$REF" ]; then
    git clone --quiet --depth 1 --branch "$REF" "$URL" "$DIR" || exit 2
else
    git clone --quiet --depth 1 "$URL" "$DIR" || exit 2
fi
cd "$DIR"
git log -1 --format='commit %h %cs'

echo "### composer install"
COMPOSER_NO_BLOCKING=1 composer install --no-scripts --no-interaction --no-progress --ignore-platform-reqs --quiet || exit 3
php -r '$l = json_decode(file_get_contents("composer.lock"), true); foreach ($l["packages"] as $p) { if ($p["name"] === "laravel/framework") echo "laravel/framework ", $p["version"], PHP_EOL; }'
find app -name '*.php' | wc -l | sed 's/^/php files in app: /'

[ -f .env ] || cp .env.example .env
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force --no-interaction > /dev/null 2>&1 || true

# Apps that query the database while booting need one: use SQLite and migrate.
if ! php artisan --version > /dev/null 2>&1; then
    echo "### app does not boot without a database, using SQLite"
    touch database/scorecard.sqlite
    sed -i '/^DB_/d' .env
    printf 'DB_CONNECTION=sqlite\nDB_DATABASE=%s/database/scorecard.sqlite\n' "$DIR" >> .env
    sed -i 's/^APP_KEY=.*/APP_KEY=/' .env
    php artisan key:generate --force --no-interaction > /dev/null 2>&1 || true
    php artisan migrate --force --no-interaction > /dev/null 2>&1 || echo "migrate failed"
    php artisan --version > /dev/null 2>&1 || { echo "app still does not boot"; exit 5; }
fi

echo "### require laravel-scorecard"
composer config repositories.scorecard '{"type": "path", "url": "'"$PKG"'", "options": {"symlink": true}}'
COMPOSER_NO_BLOCKING=1 composer require --dev "jtargosz/laravel-scorecard:*@dev" --no-scripts --no-interaction --no-progress --ignore-platform-reqs --quiet \
    || COMPOSER_NO_BLOCKING=1 composer require --dev "jtargosz/laravel-scorecard:*@dev" -W --no-scripts --no-interaction --no-progress --ignore-platform-reqs --quiet \
    || exit 4
php artisan package:discover --ansi > /dev/null 2>&1 || true

echo "### scorecard (default memory_limit, with composer audit)"
php artisan scorecard -v --format=json --output="$OUT/$NAME.json" 2> "$OUT/$NAME.err"
STATUS=$?
grep -h "Scored" "$OUT/$NAME.err" | tee "$OUT/$NAME.time"

php artisan scorecard --production --offline --format=json --output="$OUT/$NAME-production.json" 2>> "$OUT/$NAME.err"
php artisan scorecard --offline 2>/dev/null | tail -n 45

echo "exit $STATUS"
