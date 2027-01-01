#!/usr/bin/env bash
# Brings the newest program to the test system: a copy of the database first, then the program, then the tables.
set -euo pipefail
cd "$(dirname "$0")/../.."
compose="docker compose -f deploy/test/compose.yaml"
copies=/var/backups/bwm-test; mkdir -p "$copies"; chmod 700 "$copies"; umask 077
$compose exec -T postgres pg_dump -U postgres -Fc bwm > "$copies/bwm-$(date +%Y%m%d-%H%M%S).dump"
ls -1t "$copies"/bwm-*.dump | tail -n +4 | xargs -r rm --
[ "${BWM_STAY:-}" = 1 ] || { git fetch -q --depth 1 origin main && git checkout -q -B main FETCH_HEAD; }
docker tag bwm-test:latest bwm-test:before
docker build --progress plain -f deploy/test/Dockerfile -t bwm-test:latest . > /var/log/bwm-test-build.log 2>&1 || { tail -40 /var/log/bwm-test-build.log; echo; echo "STOPPED: the program could not be built. The old one still runs, if there was one."; exit 1; }
$compose run --rm -T web php artisan migrate --database=pgsql_owner --force
$compose up -d --wait --wait-timeout 240
echo "READY. To go back: docker tag bwm-test:before bwm-test:latest && $compose up -d"
