#!/usr/bin/env bash
# Takes away old programs of Docker that nobody uses. Of each program it keeps the one that runs and the two newest.
#   bash tidy.sh          only says what it would take away
#   bash tidy.sh --do     takes it away
#   bash tidy.sh --daily  takes it away now, and then every night at 03:20
# It never touches a container, a database, files of a project or a backup.
set -euo pipefail
keep=2; mode=${1:-}
[ "$(id -u)" = 0 ] || { echo "Start it as root."; exit 1; }
room() { df -h --output=avail / | tail -1 | tr -d ' '; }
before=$(room)
used=$(docker ps -aq | xargs -r docker inspect -f '{{.Image}}' | sort -u)
gone=0
# Newest first. Two names of one program count once.
while read -r name; do
    kept=" "; n=0
    while read -r made id ref; do
        [ -n "$id" ] || continue
        if [[ "$kept" == *" $id "* ]]; then continue; fi
        if grep -qx "$id" <<< "$used"; then kept+="$id "; n=$((n + 1)); continue; fi
        if [ "$n" -lt "$keep" ]; then kept+="$id "; n=$((n + 1)); continue; fi
        gone=$((gone + 1)); echo "old: $ref"
        [ -z "$mode" ] || docker rmi "$ref" > /dev/null || echo "     stays, something still needs it"
    done < <(docker images --no-trunc --format '{{.Repository}}:{{.Tag}}' "$name" | grep -v '<none>' | while read -r r; do docker inspect -f "{{.Created}} {{.Id}} $r" "$r"; done | sort -r)
done < <(docker images --format '{{.Repository}}' | grep -v '<none>' | sort -u)
if [ -z "$mode" ]; then
    echo "$gone old ones. Free now: $before. Nothing was taken away."
    exit 0
fi
docker image prune -f > /dev/null
docker builder prune -f --filter until=48h > /dev/null
if [ "$mode" = --daily ]; then
    install -m 755 "$0" /usr/local/sbin/docker-tidy
    echo '20 3 * * * root /usr/local/sbin/docker-tidy --do > /var/log/docker-tidy.log 2>&1' > /etc/cron.d/docker-tidy
    chmod 644 /etc/cron.d/docker-tidy
    echo "From now on every night at 03:20. What it did stands in /var/log/docker-tidy.log"
fi
echo "$gone old ones. Free before: $before. Free now: $(room)."
