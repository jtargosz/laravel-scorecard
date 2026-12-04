#!/bin/sh
# Runs the local checks inside a container. Usage: sh docker/check.sh [full]
# "full" also runs Pint and PHPStan (use on the newest PHP only).
cd /app || exit 2
status=0

if [ "$1" = "full" ]; then
    vendor/bin/pint --test || status=1
fi

vendor/bin/phpunit || status=1

if [ "$1" = "full" ]; then
    vendor/bin/phpstan analyse --no-progress --memory-limit=-1 || status=1
fi

exit $status
