#!/bin/sh
# Each part begins with its own fresh lists of settings, addresses and pages.
set -e
cd /app/apps/web
# Everybody can open this site. Without a test code the sign-in code would stand on the screen, and a stranger would be super admin.
if [ "$PLATFORM_DEMO" = true ] && ! echo "$PLATFORM_TEST_CODE" | grep -qE '^[0-9]{6}$'; then
    echo "It does not start without a test code: bash deploy/test/codes.sh" >&2
    exit 1
fi
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan event:cache --quiet
php artisan view:cache --quiet
exec "$@"
