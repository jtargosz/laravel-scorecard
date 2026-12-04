#!/bin/sh
# Task 2 demo: development profile, empty APP_KEY, production profile.
# Older Testbench skeletons have no APP_KEY, a real app does, so set one.
cd /app || exit 2
export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"

echo "### php artisan scorecard"
vendor/bin/testbench scorecard

echo "### APP_KEY= php artisan scorecard"
APP_KEY= vendor/bin/testbench scorecard

echo "### php artisan scorecard --production"
vendor/bin/testbench scorecard --production
