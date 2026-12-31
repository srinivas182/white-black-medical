#!/usr/bin/env bash
# Are the cells of tools/ten-cells.sh apart? It asks each database itself, tries the keys of one cell on the data of another one,
# and sends the sign-in of one cell to the website of another one. Prints one line for each question. See docs/testing/load.md.
#   tools/ten-check.sh [cells]
set -euo pipefail
ROOT=${TEN_ROOT:-$(cd "$(dirname "$0")/.." && pwd)}; RUN=${TEN_DIR:-/tmp/bwm-ten}; many=${1:-10}
ten() { "$ROOT/tools/ten-cells.sh" "$@"; }
db() { printf 'bwm_c%02d_load' "$1"; }
sql() { sudo -n -u postgres psql -qAt -v ON_ERROR_STOP=1 -d "$1" -c "$2"; }
bad=0; say() { if [ "$2" = "$3" ]; then echo "good  $1: $2"; else echo "BAD   $1: $2, and it should be $3"; bad=1; fi; }

: > "$RUN/ids"; : > "$RUN/people"; centres=0
for n in $(seq "$many"); do
    sql "$(db "$n")" 'select id from centres' >> "$RUN/ids"
    sql "$(db "$n")" 'select id from patients' >> "$RUN/people"
    c=$(sql "$(db "$n")" 'select count(*) from centres'); centres=$((centres + c))
    ten as "$n" php artisan separation:check > "$RUN/sep.$n" 2>&1 && ok=yes || ok=no
    say "cell $n, $c centres, every table closed" "$ok" yes
done
echo "      $centres centres, $(wc -l < "$RUN/people") patients in $many databases"
say 'centres that stand in two cells' "$(sort "$RUN/ids" | uniq -d | wc -l)" 0
say 'patients that stand in two cells' "$(sort "$RUN/people" | uniq -d | wc -l)" 0
say 'keys that two cells share' "$(cat "$RUN"/*.key | sort | uniq -d | wc -l)" 0

# A name from cell 2, opened by cell 3 with its own key.
name=$(sql "$(db 2)" "select locked_key from centres limit 1")
say 'cell 2 opens its own lock' "$(LOCK=$name ten as 2 php artisan tinker --execute='try { app(App\Security\KeyVault::class)->open(getenv("LOCK")); echo "opens"; } catch (Throwable) { echo "stays closed"; }' | tail -1)" opens
say 'cell 3 opens the lock of cell 2' "$(LOCK=$name ten as 3 php artisan tinker --execute='try { app(App\Security\KeyVault::class)->open(getenv("LOCK")); echo "opens"; } catch (Throwable) { echo "stays closed"; }' | tail -1)" 'stays closed'

WORKERS=1 ten serve 2 > "$RUN/web.2" 2>&1 & one=$!
WORKERS=1 ten serve 3 > "$RUN/web.3" 2>&1 & two=$!
trap 'kill $one $two 2>/dev/null || true; pkill -f "127.0.0.1:850[23]" 2>/dev/null || true' EXIT
for p in 8502 8503; do for _ in $(seq 40); do curl -fs -o /dev/null "http://127.0.0.1:$p/up" && break; sleep 0.5; done; done
cookie=$(node -e 'console.log(JSON.parse(require("fs").readFileSync(process.argv[1]))[5].cookie)' "$RUN/2.json")
code() { curl -s -o /dev/null -w '%{http_code}' -H "Cookie: $cookie" "http://127.0.0.1:$1/centre/patients"; }
say 'the sign-in of cell 2 in cell 2' "$(code 8502)" 200
say 'the sign-in of cell 2 in cell 3 (302: to the door)' "$(code 8503)" 302
exit $bad
