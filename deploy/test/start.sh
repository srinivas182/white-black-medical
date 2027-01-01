#!/bin/sh
# Each part begins with its own fresh lists of settings, addresses and pages.
set -e
cd /app/apps/web
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan event:cache --quiet
php artisan view:cache --quiet
exec "$@"
