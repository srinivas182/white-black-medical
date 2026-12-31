#!/usr/bin/env bash
# Ten cells with 1,000 made-up centres each on one computer: ten databases, ten keys, one program. Never for a live system.
#   tools/ten-cells.sh make [cells] [patients]   databases and tables, then centres. The first cell gets the whole mix (small, middle, hospital, laboratory)
#   tools/ten-cells.sh as <number> <command…>    one command as one cell, in apps/web
#   tools/ten-cells.sh serve <number>            its website on 127.0.0.1:85NN, until it is stopped
#   tools/ten-cells.sh drop                      everything away again
# See docs/testing/load.md. It needs the right to make databases (sudo -u postgres).
set -euo pipefail
ROOT=${TEN_ROOT:-$(cd "$(dirname "$0")/.." && pwd)}
RUN=${TEN_DIR:-/tmp/bwm-ten}
mkdir -p "$RUN"
name() { printf 'za-%02d' "$1"; }
db() { printf 'bwm_c%02d_load' "$1"; }
sql() { sudo -n -u postgres psql -qAt -v ON_ERROR_STOP=1 "$@"; }

as() {
    local n=$1; shift
    # An own key for each cell, as on a real server.
    [ -s "$RUN/$n.key" ] || (umask 077; echo "base64:$(head -c 32 /dev/urandom | base64)" > "$RUN/$n.key")
    mkdir -p "$RUN/$n"
    cd "$ROOT/apps/web"
    env APP_ENV=local APP_DEBUG=false APP_KEY="$(cat "$RUN/$n.key")" APP_URL="http://127.0.0.1:$((8500 + n))" DB_DATABASE="$(db "$n")" REDIS_PREFIX="ten$n-" CACHE_PREFIX="ten$n-" \
        PLATFORM_CELL="$(name "$n")" PLATFORM_CELL_ROOM=1000 PLATFORM_LAUNCH_GATE=false APP_CONFIG_CACHE="$RUN/$n/config.php" APP_ROUTES_CACHE="$RUN/$n/routes.php" "$@"
}

case ${1:-} in
    make)
        many=${2:-10}; patients=${3:-20}
        for n in $(seq "$many"); do
            [ "$(sql -c "select 1 from pg_database where datname = '$(db "$n")'")" = 1 ] && continue
            # An empty one with all tables is copied for the next: quicker, and all are the same.
            if [ "$n" = 1 ]; then
                sudo -n -u postgres psql -q -v owner_password=x -v app_password=x -v db="$(db 1)" < "$ROOT/apps/web/database/setup/roles.sql" > /dev/null
                as 1 php artisan migrate --database=pgsql_owner --force > "$RUN/tables.log"
                sql -c "create database bwm_empty_load template $(db 1) owner bwm_owner" > /dev/null
            else
                sql -c "create database $(db "$n") template bwm_empty_load owner bwm_owner" > /dev/null
            fi
        done
        echo "$many databases"
        # Two at a time: this is for a computer with two cores.
        { echo "1 --mix"; for n in $(seq 2 "$many"); do echo "$n --patients=$patients --big=2000"; done; } | xargs -P 2 -L 1 bash -c 'n=$1; shift; from=$SECONDS; "'"$ROOT/tools/ten-cells.sh"'" as "$n" php artisan load:fill 1000 "$@" --out="'"$RUN"'/$n.json" > "'"$RUN"'/$n.log" 2>&1 && echo "cell $n is full, $((SECONDS - from)) s" || echo "cell $n: NOT GOOD, see '"$RUN"'/$n.log"' _
        ;;
    as) as "${@:2}";;
    serve)
        n=$2; as "$n" php artisan config:cache > /dev/null; as "$n" php artisan route:cache > /dev/null
        cd "$ROOT/apps/web/public"
        as "$n" bash -c "cd public && PHP_CLI_SERVER_WORKERS=${WORKERS:-4} exec php -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -S 127.0.0.1:$((8500 + n)) ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php";;
    drop)
        for d in $(sql -c "select datname from pg_database where datname ~ '^bwm_(c[0-9][0-9]|empty)_load$'"); do sql -c "drop database $d with (force)" > /dev/null; done
        redis-cli --scan --pattern 'ten*' | xargs -r redis-cli del > /dev/null
        rm -rf "$RUN"; echo gone;;
    *) sed -n 2,8p "$0"; exit 2;;
esac
