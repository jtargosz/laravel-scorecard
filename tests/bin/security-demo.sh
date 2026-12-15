#!/bin/sh
# Task 7 demo on a fresh skeleton: whereRaw("id = $id") is reported, the
# fix plan says how to fix it, and after the fix --only confirms it.
#
# Usage: sh tests/bin/security-demo.sh <laravel-major>
set -eu

MAJOR="${1:?Usage: sh tests/bin/security-demo.sh <laravel-major>}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${SKELETON_DIR:-/tmp/scorecard-security-demo-$MAJOR}"

rm -rf "$DIR"
COMPOSER_NO_BLOCKING=1 COMPOSER_NO_SECURITY_BLOCKING=1 \
    composer create-project "laravel/laravel:^$MAJOR.0" "$DIR" \
    --prefer-dist --no-interaction --no-progress --quiet
cd "$DIR"
composer config repositories.scorecard '{"type": "path", "url": "'"$PKG"'", "options": {"symlink": true}}'
composer require --dev "jtargosz/laravel-scorecard:*@dev" --no-interaction --no-progress --quiet

cat > app/Http/Controllers/UserSearchController.php <<'PHP'
<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class UserSearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $id = $request->input('id');

        return User::whereRaw("id = $id")->get();
    }
}
PHP

echo "### Fix plan with the unsafe query"
php artisan scorecard --format=agent --only=sql-injection-raw || true

echo "### After the fix suggested by the plan"
sed -i 's|User::whereRaw("id = \$id")|User::whereRaw('"'"'id = ?'"'"', [$id])|' app/Http/Controllers/UserSearchController.php
grep -n "whereRaw" app/Http/Controllers/UserSearchController.php
php artisan scorecard --only=sql-injection-raw
