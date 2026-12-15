#!/bin/sh
# Task 6 demo on a fresh skeleton: a dd() left in a controller is reported
# with file, line and snippet; a scorecard-ignore comment with a reason
# moves it to the silenced list; one without a reason only adds a note.
#
# Usage: sh tests/bin/code-demo.sh <laravel-major>
set -eu

MAJOR="${1:?Usage: sh tests/bin/code-demo.sh <laravel-major>}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${SKELETON_DIR:-/tmp/scorecard-code-demo-$MAJOR}"

rm -rf "$DIR"
COMPOSER_NO_BLOCKING=1 COMPOSER_NO_SECURITY_BLOCKING=1 \
    composer create-project "laravel/laravel:^$MAJOR.0" "$DIR" \
    --prefer-dist --no-interaction --no-progress --quiet
cd "$DIR"
composer config repositories.scorecard '{"type": "path", "url": "'"$PKG"'", "options": {"symlink": true}}'
composer require --dev "jtargosz/laravel-scorecard:*@dev" --no-interaction --no-progress --quiet

mkdir -p app/Http/Controllers
cat > app/Http/Controllers/OrderController.php <<'PHP'
<?php

namespace App\Http\Controllers;

class OrderController extends Controller
{
    public function show(int $id)
    {
        $order = ['id' => $id, 'total' => 120];

        dd($order);

        return response()->json($order);
    }
}
PHP

echo "### dd() left in the controller"
php artisan scorecard --only=debug-calls-left || true

echo "### With // scorecard-ignore debug-calls-left (no reason)"
sed -i 's|        dd(\$order);|        dd($order); // scorecard-ignore debug-calls-left|' app/Http/Controllers/OrderController.php
php artisan scorecard --only=debug-calls-left || true

echo "### With a reason"
sed -i 's|// scorecard-ignore debug-calls-left|// scorecard-ignore debug-calls-left: temporary, remove after the payment fix|' app/Http/Controllers/OrderController.php
php artisan scorecard --only=debug-calls-left
