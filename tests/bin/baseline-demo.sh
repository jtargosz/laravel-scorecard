#!/bin/sh
# Task 9 demo on a fresh skeleton: record existing technical debt in a
# baseline, CI passes, then one new dd() fails CI because of that one issue.
#
# Usage: sh tests/bin/baseline-demo.sh <laravel-major>
set -eu

MAJOR="${1:?Usage: sh tests/bin/baseline-demo.sh <laravel-major>}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${SKELETON_DIR:-/tmp/scorecard-baseline-demo-$MAJOR}"

rm -rf "$DIR"
COMPOSER_NO_BLOCKING=1 COMPOSER_NO_SECURITY_BLOCKING=1 \
    composer create-project "laravel/laravel:^$MAJOR.0" "$DIR" \
    --prefer-dist --no-interaction --no-progress --quiet
cd "$DIR"
composer config repositories.scorecard '{"type": "path", "url": "'"$PKG"'", "options": {"symlink": true}}'
composer require --dev "jtargosz/laravel-scorecard:*@dev" --no-interaction --no-progress --quiet

# Existing technical debt.
cat > app/Http/Controllers/LegacyReportController.php <<'PHP'
<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class LegacyReportController extends Controller
{
    public function __invoke(Request $request)
    {
        $token = env('REPORTS_TOKEN');
        dump($request->all());

        return User::create($request->all());
    }
}
PHP

CI="php artisan scorecard --ci --offline --fail-on=medium"

echo "### Before the baseline: CI fails on the debt"
if $CI > /dev/null 2>&1; then echo "UNEXPECTED: passed"; exit 1; else echo "exit 1 as expected"; fi

echo "### php artisan scorecard:baseline"
php artisan scorecard:baseline --offline

echo "### CI with the baseline"
$CI
echo "exit 0"

echo "### A new dd() in another controller"
cat > app/Http/Controllers/CheckoutController.php <<'PHP'
<?php

namespace App\Http\Controllers;

class CheckoutController extends Controller
{
    public function __invoke()
    {
        dd(session()->all());
    }
}
PHP

set +e
$CI
STATUS=$?
set -e
echo "exit $STATUS"
test "$STATUS" -eq 1
