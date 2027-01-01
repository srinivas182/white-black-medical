#!/usr/bin/env bash
# Sets up the test system on a server with Docker, also beside other projects. It can be started again: what is there stays.
#   sudo bash deploy/test/install.sh
# It touches only things named bwm. It never removes anything of another project.
set -euo pipefail
cd "$(dirname "$0")/../.."
keep=/etc/bwm
stop() { echo; echo "STOPPED: $1"; echo "Nothing else was changed."; exit 1; }
step() { echo; echo "== $1"; }

step "Is this server ready?"
[ "$(id -u)" = 0 ] || stop "Start it as root."
docker compose version > /dev/null 2>&1 || stop "Docker with Compose is missing."
if ! docker ps --format '{{.Names}}' | grep -q '^bwm-web-1$'; then
    for port in 80 443; do
        other=$(ss -ltnpH "sport = :$port" | head -1)
        [ -z "$other" ] || stop "Something else uses port $port already: $other"
    done
fi
free=$(df --output=avail -BG "$(docker info -f '{{.DockerRootDir}}')" | tail -1 | tr -dc 0-9)
memory=$(awk '/^MemTotal/ {print int($2 / 1024)}' /proc/meminfo)
[ -f "$keep/app.env" ] || [ "$free" -ge 12 ] || stop "Only $free GB of the disk are free. It needs 12."
[ "$memory" -ge 3500 ] || stop "This server has only $memory MB of memory. It needs 4 GB, and 8 GB beside another project."
echo "Free disk: $free GB. Memory: $memory MB."

if [ ! -f "$keep/app.env" ]; then
    step "Some questions"
    site=${BWM_SITE:-}; door=${BWM_DOOR_USER:-}; word=${BWM_DOOR_WORD:-}
    [ -n "$site" ] || read -rp "Address of the site [blackandwhitemedical.com]: " site
    site=${site:-blackandwhitemedical.com}
    [[ "$site" =~ ^[a-z0-9.-]+$ ]] || stop "This is not an address: $site"
    [ -n "$door" ] || read -rp "Name for the door of the site [tester]: " door
    door=${door:-tester}
    [[ "$door" =~ ^[a-zA-Z0-9_-]+$ ]] || stop "Only letters and numbers in the name."
    if [ -z "$word" ]; then
        read -rsp "Password for the door, at least 12 characters (you will not see it): " word; echo
        read -rsp "The same password once more: " again; echo
        [ "$word" = "$again" ] || stop "The two passwords are not the same."
    fi
    [ "${#word}" -ge 12 ] || stop "The password is too short."
fi

step "Building the program. The first time takes some minutes"
mkdir -p "$keep/sites"; chmod 700 "$keep"; chmod 755 "$keep/sites"
docker build --progress plain --build-arg "VERSION=$(git rev-parse --short HEAD 2> /dev/null || echo unknown)" -f deploy/test/Dockerfile -t bwm:latest . > /var/log/bwm-build.log 2>&1 || { tail -40 /var/log/bwm-build.log; echo; echo "STOPPED: the program could not be built. The old one still runs, if there was one."; exit 1; }

if [ ! -f "$keep/app.env" ]; then
    step "Making the keys on this server"
    mkdir -p "$keep"; chmod 700 "$keep"; umask 077
    secret() { openssl rand -hex 24; }
    run() { docker run --rm --entrypoint "" bwm:latest "$@"; }
    hash=$(printf '%s' "$word" | docker run --rm -i --entrypoint "" bwm:latest sh -c 'read -r w || true; frankenphp hash-password --plaintext "$w"')
    [[ "$hash" == \$2* ]] || stop "The password could not be locked."
    backup=$(docker run --rm --user 0 --entrypoint "" -v "$keep:/keep" bwm:latest php artisan backup:key /keep/backup-private.key | sed -n 's/^BACKUP_PUBLIC_KEY=//p')
    [ -n "$backup" ] || stop "The key for the backups could not be made."
    admin=$(secret); owner=$(secret); app=$(secret); copy=$(secret)
    cat > "$keep/database.env" <<X
POSTGRES_PASSWORD=$admin
X
    cat > "$keep/roles.env" <<X
OWNER=$owner
APP=$app
COPY=$copy
RESTORE=$(secret)
X
    cat > "$keep/app.env.new" <<X
APP_NAME=Black and White Medicals
APP_ENV=staging
APP_KEY=base64:$(openssl rand -base64 32)
APP_DEBUG=false
APP_URL=https://$site
LOG_CHANNEL=stderr
LOG_LEVEL=warning
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=bwm
DB_USERNAME=bwm_app
DB_PASSWORD=$app
DB_OWNER_USERNAME=bwm_owner
DB_OWNER_PASSWORD=$owner
DB_BACKUP_PASSWORD=$copy
BACKUP_DISK=local
BACKUP_PUBLIC_KEY=$backup
BACKUP_PG_BIN=/usr/lib/postgresql/18/bin
SESSION_DRIVER=redis
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
MAIL_MAILER=log
PLATFORM_DEMO=true
PLATFORM_LOOK_AROUND=false
PLATFORM_LAUNCH_GATE=false
PLATFORM_CELL=za-test
PLATFORM_CELL_TEST=true
PLATFORM_COUNTRY=ZA
PLATFORM_DATA_PLACE=Test server, made-up people only
PLATFORM_HOSTS=$site
PHONE_INDEX_KEY=$(openssl rand -hex 32)
SITE_NAME=$site
SITE_TLS=${BWM_TLS:-}
DOOR_USER=$door
DOOR_HASH=$hash
X
    # Only now it counts as made. A stop before this line starts from the beginning.
    mv "$keep/app.env.new" "$keep/app.env"
fi

compose="docker compose -f deploy/test/compose.yaml"
step "Database"
$compose up -d --wait postgres redis
there() { $compose exec -T postgres psql -U postgres -Atc "select count(*) from pg_database where datname = 'bwm'"; }
if [ "$(there)" = 0 ]; then
    . "$keep/roles.env"
    $compose exec -T postgres psql -q -U postgres -v owner_password="$OWNER" -v app_password="$APP" -v db=bwm -f - < apps/web/database/setup/roles.sql
    $compose exec -T postgres psql -q -U postgres -v backup_password="$COPY" -v restore_password="$RESTORE" -f - < apps/web/database/setup/backup-roles.sql
fi
$compose run --rm -T web php artisan migrate --database=pgsql_owner --force

step "Starting"
$compose up -d --wait --wait-timeout 240
$compose ps --format 'table {{.Service}}\t{{.Status}}'
site=$(sed -n 's/^SITE_NAME=//p' "$keep/app.env")
echo; echo "READY: https://$site"
echo "The keys are in $keep, only for root. Show them to nobody and send them to nobody."
