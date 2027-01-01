#!/usr/bin/env bash
# Brings a new program to the test system: a copy of the database first, then the program, then the tables.
# When the new one does not come up, the old one is started again.
#   sudo bash deploy/test/update.sh            the newest one of main
#   sudo bash deploy/test/update.sh <commit>   exactly this one
# All of it stands in one function: bash has read it to the end before the files change.
set -euo pipefail
update() {
    cd "$(dirname "$0")/../.."
    [ "$(id -u)" = 0 ] || { echo "Start it as root."; exit 1; }
    exec 9> /run/bwm-update.lock
    flock -n 9 || { echo "An update runs already."; exit 0; }
    local compose="docker compose -f deploy/test/compose.yaml" copies=/var/backups/bwm was now
    mkdir -p "$copies"; chmod 700 "$copies"; umask 077
    $compose exec -T postgres pg_dump -U postgres -Fc bwm > "$copies/bwm-$(date +%Y%m%d-%H%M%S).dump"
    ls -1t "$copies"/bwm-*.dump | tail -n +4 | xargs -r rm --
    was=$(git rev-parse HEAD 2> /dev/null || echo unknown)
    umask 022
    [ "${BWM_STAY:-}" = 1 ] || { git fetch -q --depth 1 origin "${1:-main}"; git checkout -q -f -B main FETCH_HEAD; }
    now=$(git rev-parse --short HEAD 2> /dev/null || echo unknown)
    back() {
        echo "The new program did not come up. The old one starts again."
        docker tag bwm:before bwm:latest
        [ "${BWM_STAY:-}" = 1 ] || git checkout -q -f -B main "$was"
        docker compose -f deploy/test/compose.yaml up -d --wait --wait-timeout 240 && echo "BACK: the old program runs."
        exit 1
    }
    bash deploy/test/codes.sh --missing > /dev/null
    docker tag bwm:latest bwm:before
    docker build --progress plain --build-arg "VERSION=$now" -f deploy/test/Dockerfile -t bwm:latest . > /var/log/bwm-build.log 2>&1 || { tail -40 /var/log/bwm-build.log; back; }
    # New tables only add, so the old program works with them too.
    $compose run --rm -T web php artisan migrate --database=pgsql_owner --force || back
    $compose up -d --wait --wait-timeout 240 || back
    echo "READY: $now runs."
}
update "$@"; exit
