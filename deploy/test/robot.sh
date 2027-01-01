#!/usr/bin/env bash
# A second address of the same test system, test.<site>, with a password of its own. For our tests from outside after each update.
#   sudo bash deploy/test/robot.sh         makes it, or a new password
#   sudo bash deploy/test/robot.sh --off   closes it
set -euo pipefail
cd "$(dirname "$0")/../.."
keep=/etc/bwm; file="$keep/sites/test.caddy"
site=$(sed -n 's/^SITE_NAME=//p' "$keep/app.env")
hosts() { sed -i "s/^PLATFORM_HOSTS=.*/PLATFORM_HOSTS=$1/" "$keep/app.env"; docker compose -f deploy/test/compose.yaml up -d --force-recreate --wait --wait-timeout 240 web worker clock > /dev/null 2>&1; }
if [ "${1:-}" = --off ]; then rm -f "$file"; hosts "$site"; echo "Closed."; exit 0; fi
word=$(openssl rand -hex 12)
hash=$(docker run --rm --entrypoint "" bwm:latest frankenphp hash-password --plaintext "$word")
[[ "$hash" == \$2* ]] || { echo "The password could not be locked."; exit 1; }
mkdir -p "$keep/sites"; chmod 755 "$keep/sites"
printf 'test.%s {\n\t{$SITE_TLS}\n\timport inside robot %s\n}\n' "$site" "$hash" > "$file"; chmod 644 "$file"
hosts "$site,test.$site"
echo "READY: https://test.$site"
echo "Name: robot"
echo "Password: $word"
echo "It opens only this test system with made-up people. Make a new one at any time with the same command."
