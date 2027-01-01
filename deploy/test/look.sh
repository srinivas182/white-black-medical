#!/usr/bin/env bash
# Looks at the site from outside: is the door closed, are robots told to stay away, and does it open with the password?
#   bash deploy/test/look.sh blackandwhitemedical.com tester 'the password'
set -euo pipefail
site=$1; who=$2; word=$3; more=()
# On the server itself, before the address points to it.
[ "${4:-}" != --here ] || more=(-k --resolve "$site:443:127.0.0.1" --resolve "www.$site:443:127.0.0.1" --resolve "$site:80:127.0.0.1")
get() { curl -sS -m 30 -o /dev/null -D - "${more[@]}" "$@" | tr -d '\r'; }
must() { if [ "$2" = yes ]; then echo "ok      $1"; else echo "WRONG   $1"; bad=1; fi; }
has() { grep -qiE "$2" <<< "$1" && echo yes || echo no; }
bad=0
for page in / /sign-in /demo /up /api/v1/me /build/manifest.json /favicon.svg; do
    must "closed without the password: $page" "$(has "$(get "https://$site$page")" '^HTTP/[0-9.]+ 401')"
done
must "a wrong password is refused" "$(has "$(get -u "$who:wrong" "https://$site/")" '^HTTP/[0-9.]+ 401')"
must "noindex also where the door is closed" "$(has "$(get "https://$site/")" '^x-robots-tag: noindex, nofollow')"
[[ "$site" == test.* ]] || must "noindex on the www address" "$(has "$(get "https://www.$site/")" '^x-robots-tag: noindex')"
must "robots.txt can be read" "$(has "$(get "https://$site/robots.txt")" '^HTTP/[0-9.]+ 200')"
must "robots of AI services are told to stay away" "$(has "$(curl -sS "${more[@]}" "https://$site/robots.txt")" '^User-agent: GPTBot')"
must "the version can be read" "$(has "$(curl -sS "${more[@]}" "https://$site/version.txt")" '^[0-9a-f]{7,12}$|^unknown$')"
must "http goes to https" "$(has "$(get "http://$site/")" '^location: https://')"
open=$(get -u "$who:$word" "https://$site/sign-in")
must "opens with the password" "$(has "$open" '^HTTP/[0-9.]+ 200')"
must "noindex inside too" "$(has "$open" '^x-robots-tag: noindex')"
must "the cookie travels only with https" "$(has "$open" '^set-cookie: .*secure')"
must "the built pages are there" "$(has "$(get -u "$who:$word" "https://$site/build/manifest.json")" '^HTTP/[0-9.]+ 200')"
[ "$bad" = 0 ] && echo "All is well." || { echo "Something is wrong."; exit 1; }
