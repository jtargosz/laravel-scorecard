#!/bin/sh
# Installs laravel/mcp into the container's vendor/ for the MCP tests,
# like the Laravel 12+ CI jobs do. composer.json is restored afterwards,
# so the package never requires laravel/mcp (it would block Laravel 9-11).
#
# Usage: docker compose run --rm -T php86 sh docker/with-mcp.sh
set -eu
cd /app

cp composer.json /tmp/composer.json.orig
trap 'cp /tmp/composer.json.orig composer.json' EXIT

composer require --dev laravel/mcp -W --no-interaction --no-progress --quiet
composer show laravel/mcp | grep -E '^versions'
