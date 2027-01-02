#!/usr/bin/env bash
# The server looks by itself every five minutes: is there a new program in main, and are all its checks green? Then it takes it.
# Nobody outside gets a key of this server, and GitHub cannot sign in here.
#   sudo bash deploy/test/auto.sh --on       from now on by itself
#   sudo bash deploy/test/auto.sh --off      only by hand again
#   sudo bash deploy/test/auto.sh            look now
#   bash deploy/test/auto.sh --ask <commit>  only say how its checks are
set -euo pipefail
look() {
    cd "$(dirname "$0")/../.."
    local cron=/etc/cron.d/bwm-auto failed=/etc/bwm/failed here new state
    checks() {
        curl -fsS -m 30 "https://api.github.com/repos/srinivas182/white-black-medical/commits/$1/check-runs?per_page=100" | python3 -I -c '
import json, sys
runs = {}
for r in json.load(sys.stdin)["check_runs"]:
    # The live tests look at this server after it has the new program. Waiting for them would be waiting for ourselves.
    if r["name"] == "live": continue
    if r["name"] not in runs or r["id"] > runs[r["name"]]["id"]: runs[r["name"]] = r
ends = [r["conclusion"] for r in runs.values()]
if not {"checks", "before", "server"} <= set(runs) or None in ends: print("waits")
else: print("green" if set(ends) == {"success"} else "red")'
    }
    # A merge repeats the same checks for most of an hour. When the merged program is letter for letter the one of the branch,
    # and every check of the branch is green, the answer is known already. The repeat still runs, and one that is red stops as before.
    judge() {
        local said branch
        said=$(checks "$1")
        if [ "$said" = waits ]; then
            git cat-file -e "$1^2^{tree}" 2> /dev/null || git fetch -q --depth 2 https://github.com/srinivas182/white-black-medical.git "$1" 2> /dev/null || true
            branch=$(git rev-parse -q --verify "$1^2" || true)
            if [ -n "$branch" ] && [ "$(git rev-parse -q --verify "$1^{tree}")" = "$(git rev-parse -q --verify "$branch^{tree}")" ] && [ "$(checks "$branch")" = green ]; then said=green; fi
        fi
        echo "$said"
    }
    case "${1:-}" in
        --ask) judge "$2"; return ;;
        --on)
            echo "*/5 * * * * root /bin/bash $PWD/deploy/test/auto.sh >> /var/log/bwm-auto.log 2>&1" > "$cron"; chmod 644 "$cron"
            echo "On. New programs come by themselves when all checks are green. What happened stands in /var/log/bwm-auto.log"; return ;;
        --off) rm -f "$cron"; echo "Off. Use deploy/test/update.sh"; return ;;
    esac
    here=$(git rev-parse HEAD)
    new=$(git ls-remote https://github.com/srinivas182/white-black-medical.git refs/heads/main | cut -f1)
    [ -n "$new" ] && [ "$new" != "$here" ] || return 0
    # One that did not come up is not tried again and again.
    [ "$(cat "$failed" 2> /dev/null || true)" != "$new" ] || return 0
    state=$(judge "$new")
    echo "$(date '+%F %T')  new: ${new:0:8}, checks: $state"
    [ "$state" = green ] || return 0
    if bash deploy/test/update.sh "$new"; then echo "$(date '+%F %T')  done"; else echo "$new" > "$failed"; echo "$(date '+%F %T')  NOT taken, see above"; fi
}
look "$@"; exit
