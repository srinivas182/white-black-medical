#!/usr/bin/env bash
# Two sites of one cell on one computer: two database servers, two memories, two stores of files, two websites. Made-up people only.
# It practises docs/second-site.md before there is a hosting, and measures it: the first site is killed in the middle of work, the second one takes over,
# the old one comes back and has to stand still, is built new as the follower, and then takes over again in order.
# Never for a live system. Run it as root or as postgres: deploy/practice/second-site.sh
# It deletes nothing. Everything lies in one new folder in /tmp, and the last line says which one.
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
HOME_DIR=$(mktemp -d /tmp/bwm-sites.XXXXXX)
BIN=${PG_BIN:-$(pg_config --bindir)}
DB=bwm_sites
export WORD; WORD=$(head -c 18 /dev/urandom | base64 | tr -d '+/=')
KEY="base64:$(head -c 32 /dev/urandom | base64)"
PHONES=$(head -c 24 /dev/urandom | base64 | tr -d '+/=')
ONE=0821110001; TWO=0821110002
n() { [ "$1" = a ] && echo 1 || echo 2; }
other() { [ "$1" = a ] && echo b || echo a; }
as_pg() { if [ "$(id -u)" = 0 ]; then setpriv --reuid=postgres --regid=postgres --init-groups "$@"; else "$@"; fi; }
sql() { PGPASSWORD=$WORD psql -XAtq -h 127.0.0.1 -p "544$(n "$1")" -U "$2" "$DB" -c "$3"; }
super() { PGPASSWORD=$WORD psql -XAtq -h 127.0.0.1 -p "544$(n "$1")" -U postgres "$2" -c "$3"; }
say() { printf '\n== %s\n' "$*"; }
now() { date +%s.%N; }
since() { awk -v a="$1" -v b="$(now)" 'BEGIN { printf "%.1f", b - a }'; }

# Runs something as one site. What is set here wins over .env.
as() {
    local s=$1; shift
    (cd "$ROOT/apps/web" && env APP_ENV=local APP_DEBUG=false PLATFORM_DEMO=true PLATFORM_LAUNCH_GATE=false PLATFORM_HOSTS= APP_KEY="$KEY" PHONE_INDEX_KEY="$PHONES" APP_URL=http://localhost:8410 \
        PLATFORM_CELL=za-practice PLATFORM_VERSION=practice PLATFORM_SITE="$s" PLATFORM_OWN_SITE="http://127.0.0.1:841$(n "$s")" PLATFORM_OTHER_SITE="http://127.0.0.1:841$(n "$(other "$s")")" \
        DB_HOST=127.0.0.1 DB_PORT="544$(n "$s")" DB_DATABASE=$DB DB_USERNAME=bwm_app DB_PASSWORD="$WORD" DB_OWNER_USERNAME=bwm_owner DB_OWNER_PASSWORD="$WORD" \
        REDIS_HOST=127.0.0.1 REDIS_PORT="639$(n "$s")" REDIS_PREFIX=practice- LARAVEL_STORAGE_PATH="$HOME_DIR/$s/storage" SITE_CODE_1="${CODE1:-}" SITE_CODE_2="${CODE2:-}" "$@")
}
pg() { as_pg "$BIN/pg_ctl" -D "$HOME_DIR/$1/db" -l "$HOME_DIR/$1/db.log" -w "${@:2}" > /dev/null; }
start() {
    redis-server --port "639$(n "$1")" --save "" --daemonize yes --dir "$HOME_DIR/$1" --pidfile "$HOME_DIR/$1/redis.pid" > /dev/null
    (as "$1" setsid bash -c "echo \$\$ > '$HOME_DIR/$1/web.pid'; cd public && PHP_CLI_SERVER_WORKERS=3 exec php -S 127.0.0.1:841$(n "$1") ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php" > "$HOME_DIR/$1/web.log" 2>&1 &)
    for _ in $(seq 100); do curl -s --noproxy 127.0.0.1 -o /dev/null "http://127.0.0.1:841$(n "$1")/up" && return 0; sleep 0.1; done
    echo "The website of $1 does not start"; exit 1
}
# Stops only what this script has started: the numbers come from its own folder.
halt() {
    local web memory
    web=$(cat "$HOME_DIR/$1/web.pid" 2> /dev/null || true); memory=$(cat "$HOME_DIR/$1/redis.pid" 2> /dev/null || true)
    [ -z "$web" ] || kill -9 -- "-$web" 2> /dev/null || true
    [ -z "$memory" ] || kill -9 "$memory" 2> /dev/null || true
    : > "$HOME_DIR/$1/web.pid"; : > "$HOME_DIR/$1/redis.pid"
}
end() {
    [ -z "${WORK:-}" ] || kill "$WORK" 2> /dev/null || true
    for s in a b; do halt $s; pg $s stop -m immediate 2> /dev/null || true; done
    printf '\nEverything of this practice lies in %s\n' "$HOME_DIR"
}
trap end EXIT
answer() { curl -s --noproxy 127.0.0.1 -o /dev/null -w '%{http_code}' "http://127.0.0.1:841$(n "$1")$2" || true; }
until_writes() { until [ "$(answer "$1" /writes)" = 200 ]; do sleep 0.1; done; }
files() { mkdir -p "$HOME_DIR/$2/storage/app"; cp -a "$HOME_DIR/$1/storage/app/." "$HOME_DIR/$2/storage/app/"; }
codes() {
    local both
    both=$(as "$1" php artisan tinker --execute="foreach (['$ONE', '$TWO'] as \$p) { echo app(PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp(App\Identity\Account::query()->firstWhere('phone_index', App\Identity\Phone::from(\$p)->index())->authenticator_secret), ' '; }" | grep -oE '[0-9]{6}')
    CODE1=$(sed -n 1p <<< "$both"); CODE2=$(sed -n 2p <<< "$both")
}
follow() { # $1 follows $2. An old database is put aside, never deleted
    [ ! -e "$HOME_DIR/$1/db" ] || mv "$HOME_DIR/$1/db" "$HOME_DIR/$1/db.old"
    PGPASSWORD=$WORD as_pg "$BIN/pg_basebackup" -h 127.0.0.1 -p "544$(n "$2")" -U bwm_follow -D "$HOME_DIR/$1/db" -R -X stream -c fast
    echo "port = 544$(n "$1")" >> "$HOME_DIR/$1/db/postgresql.auto.conf"
    pg "$1" start
}
work() { # writes line after line, as people do, and remembers what the database has promised to keep
    local i=0
    while :; do i=$((i + 1)); { sql "$1" bwm_owner "insert into practice_lines (n) values ($i)" 2> /dev/null && echo "$i" > "$HOME_DIR/promised"; } || sleep 0.05; done
}
rest() { kill "$WORK" 2> /dev/null || true; wait "$WORK" 2> /dev/null || true; WORK=; }
must() { if [ "$1" = "$2" ]; then echo "right: $3"; else echo "WRONG: $3 (is '$1', should be '$2')"; exit 1; fi; }

chmod 755 "$HOME_DIR"
for s in a b; do mkdir -p "$HOME_DIR/$s"/storage/{app/private,framework/{views,cache/data,sessions},logs}; done
[ "$(id -u)" != 0 ] || chown postgres "$HOME_DIR/a" "$HOME_DIR/b"

say "The first site"
echo "$WORD" > "$HOME_DIR/a/word"; chmod 644 "$HOME_DIR/a/word"
as_pg "$BIN/initdb" -D "$HOME_DIR/a/db" -A scram-sha-256 -U postgres --pwfile="$HOME_DIR/a/word" > /dev/null
printf "port = 5441\nlisten_addresses = '127.0.0.1'\nunix_socket_directories = ''\nwal_level = replica\nwal_keep_size = 256MB\n" >> "$HOME_DIR/a/db/postgresql.conf"
pg a start
super a postgres "create role bwm_owner login password '$WORD' nobypassrls"
super a postgres "create role bwm_app login password '$WORD' nobypassrls"
super a postgres "create role bwm_backup login password '$WORD' bypassrls"
super a postgres "create role bwm_follow login replication password '$WORD'"
super a postgres "create database $DB"
super a $DB "grant create on database $DB to bwm_owner"
super a $DB "grant create, usage on schema public to bwm_owner"
super a $DB "grant usage on schema public to bwm_app"
super a $DB "grant execute on function pg_promote(boolean, integer) to bwm_owner"
sql a bwm_owner "alter default privileges in schema public grant select, insert, update, delete on tables to bwm_app"
sql a bwm_owner "alter default privileges in schema public grant usage, select on sequences to bwm_app"
start a
as a php artisan migrate --database=pgsql_owner --force > /dev/null
sql a bwm_owner "create table practice_lines (n int primary key, at timestamptz default clock_timestamp())"
as a php artisan hq:add $ONE 'Lindiwe Maseko' > /dev/null
as a php artisan hq:add $TWO 'Sipho Nkosi' hq-support > /dev/null
as a php artisan tinker --execute="foreach (['$ONE', '$TWO'] as \$p) { App\Identity\Account::forPhone(App\Identity\Phone::from(\$p))->forceFill(['authenticator_secret' => app(PragmaRX\Google2FA\Google2FA::class)->generateSecretKey(32), 'authenticator_confirmed_at' => now()])->save(); }" > /dev/null

say "The second site follows"
follow b a
start b
as a php artisan site:look; files a b; sleep 1; as b php artisan site:look
must "$(answer a /writes) $(answer b /writes)" "200 503" "only the first site says that it works"
must "$(answer b /sign-in)" 503 "nobody can sign in on the second site"
as b php artisan site:ready

say "The first site dies in the middle of work"
work a & WORK=$!
sleep 6
as a php artisan site:look > /dev/null; files a b
sleep $((31 - $(date +%s) % 30)); codes a
kill -9 "$(head -1 "$HOME_DIR/a/db/postmaster.pid")"; halt a
T0=$(now)
sleep 1; rest
PROMISED=$(cat "$HOME_DIR/promised")
if as b php artisan site:switch --first=$ONE --second=$TWO; then echo "WRONG: it switched, and nobody had said that the first site is off"; exit 1; fi
T1=$(now)
as b php artisan site:switch --first=$ONE --second=$TWO --off="Practice: the script has killed it"
until_writes b
FORCED=$(since "$T1"); ALL=$(since "$T0")
must "$(answer b /sign-in)" 200 "people can sign in on the second site"
LOST=$((PROMISED - $(sql b bwm_owner "select count(*) from practice_lines"))); [ $LOST -gt 0 ] || LOST=0
sql b bwm_owner "insert into practice_lines (n) values (1000001)"

say "The old first site comes back by itself"
sleep 2; pg a start; start a
must "$(answer a /writes)" 503 "it does not say that it works"
must "$(answer a /sign-in)" 503 "nobody can sign in there"
if sql a bwm_owner "insert into practice_lines (n) values (2000001)" 2> "$HOME_DIR/no"; then echo "WRONG: its database still writes"; exit 1; fi
echo "right: its database refuses ($(head -1 "$HOME_DIR/no" | cut -c1-80))"
if as a php artisan site:go --first=$ONE --second=$TWO --why="Practice of the script"; then echo "WRONG: it went on"; exit 1; fi

say "It is built new, and follows"
halt a; pg a stop -m fast
T2=$(now); follow a b; BUILD=$(since "$T2")
start a
as b php artisan site:look; files b a; sleep 1; as a php artisan site:look
as a php artisan site:ready

say "The way back, in order, in the middle of work"
sql b bwm_owner "delete from practice_lines"; echo 0 > "$HOME_DIR/promised"
work b & WORK=$!
sleep $((31 - $(date +%s) % 30)); codes a
T3=$(now)
as a php artisan site:switch --first=$ONE --second=$TWO
until_writes a
PLANNED=$(since "$T3")
sleep 1; rest
BACK=$(($(cat "$HOME_DIR/promised") - $(sql a bwm_owner "select count(*) from practice_lines")))
[ $BACK -gt 0 ] || BACK=0
must "$BACK" 0 "no line is missing of $(cat "$HOME_DIR/promised")"
must "$(answer a /writes) $(answer b /writes)" "200 503" "only one site says that it works"

say "Measured on this computer"
printf 'First site dead, from the command until people can sign in:  %s s\n' "$FORCED"
printf 'The same from the failure, when nobody has to be called:     %s s\n' "$ALL"
printf 'Lines that were promised and are missing:                    %s of %s\n' "$LOST" "$PROMISED"
printf 'Building the old site new, small database:                   %s s\n' "$BUILD"
printf 'The way back, from the command until people can sign in:     %s s, missing %s\n' "$PLANNED" "$BACK"
