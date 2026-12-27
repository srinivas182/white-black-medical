#!/usr/bin/env bash
# Three cells on one computer: own databases, own servers, own workers, own timers. Made-up centres only.
# It practises what deploy/update-cells.mjs does, before there is a hosting. Never for a live system: it starts PHP's own small server.
#
#   deploy/practice/cells.sh new <version> <folder>   the program of a version: a full copy of the repository, with vendor and public/build
#   deploy/practice/cells.sh start <version>          makes the databases, starts the cells with this version, and introduces them to each other
#   deploy/practice/cells.sh stop [cell]              stops all, or one, to see that the others notice
#
# As the tool of update-cells.mjs it is called with: before|tables|switch|after <cell> <version>
set -euo pipefail
HOME_DIR=${PRACTICE_DIR:-/tmp/bwm-cells}
CELLS=(ztest za-1 za-2)
port() { case $1 in ztest) echo 8401;; za-1) echo 8402;; za-2) echo 8403;; *) echo "No cell $1" >&2; exit 2;; esac; }
db() { echo "bwm_practice_${1//-/_}"; }

# Runs something as one cell with one version. What is set here wins over .env.
as() {
    local cell=$1 version=$2; shift 2
    local n; n=$(($(port "$cell") - 8400))
    cd "$HOME_DIR/versions/$version/apps/web"
    env APP_ENV=local APP_DEBUG=false PLATFORM_DEMO=true PLATFORM_LOOK_AROUND=false PLATFORM_LAUNCH_GATE=false APP_URL="http://localhost:$(port "$cell")" DB_DATABASE="$(db "$cell")" \
        REDIS_PREFIX="practice-$cell-" CACHE_PREFIX="practice-$cell-" PLATFORM_CELL="$cell" PLATFORM_CELL_TEST="$([ "$n" = 1 ] && echo true || echo false)" PLATFORM_CELL_ROOM=1000 PLATFORM_VERSION="$version" "$@"
}

halt() {
    local cell=$1 f pid
    for f in "$HOME_DIR/run/$cell".*.pid; do
        [ -e "$f" ] || continue
        pid=$(cat "$f")
        kill -- "-$pid" 2>/dev/null || true
        rm -f "$f"
    done
}

run() {
    local cell=$1 version=$2 what
    halt "$cell"
    for what in server worker timer; do
        case $what in
            server) set -- "cd public && PHP_CLI_SERVER_WORKERS=2 exec php -S 127.0.0.1:$(port "$cell") ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php";;
            worker) set -- "exec php artisan queue:work --sleep=1 --tries=1";;
            timer) set -- "exec php artisan schedule:work";;
        esac
        # Its own group, so that everything it starts ends with it.
        (as "$cell" "$version" setsid bash -c "echo \$\$ > '$HOME_DIR/run/$cell.$what.pid'; $1" > "$HOME_DIR/run/$cell.$what.log" 2>&1 &)
    done
    for _ in $(seq 30); do curl -fs -o /dev/null "http://127.0.0.1:$(port "$cell")/up" && return 0; sleep 1; done
    echo "$cell does not answer"; return 1
}

step=${1:-}
case $step in
    before) as "$2" "$3" php artisan release:check before "$3";;
    tables) as "$2" "$3" php artisan migrate --database=pgsql_owner --force;;
    switch) run "$2" "$3";;
    after) as "$2" "$3" php artisan release:check after "$3";;
    new) mkdir -p "$HOME_DIR/versions" "$HOME_DIR/run"; rm -rf "${HOME_DIR:?}/versions/$2"; cp -a "$3" "$HOME_DIR/versions/$2";;
    start)
        for cell in "${CELLS[@]}"; do
            as "$cell" "$2" php artisan migrate --database=pgsql_owner --force > /dev/null
            as "$cell" "$2" php artisan backup:make
            as "$cell" "$2" php artisan backup:test
            run "$cell" "$2" && echo "$cell runs with $2 on $(port "$cell")"
        done;;
    stop) if [ -n "${2:-}" ]; then halt "$2"; else for cell in "${CELLS[@]}"; do halt "$cell"; done; fi;;
    artisan) as "$2" "$3" php artisan "${@:4}";;
    *) sed -n 2,11p "$0"; exit 2;;
esac
