#!/usr/bin/env bash
# Looks at the site from outside: does it open for people, is it closed for robots, and does it tell no code?
#   bash deploy/test/look.sh blackandwhitemedical.com
set -euo pipefail
site=$1; more=()
# On the server itself, before the address points to it.
[ "${2:-}" != --here ] || more=(-k --resolve "$site:443:127.0.0.1" --resolve "www.$site:443:127.0.0.1" --resolve "$site:80:127.0.0.1")
person='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0 Safari/537.36'
head_of() { curl -sS -m 30 -o /dev/null -D - "${more[@]}" -A "$person" "$@" | tr -d '\r'; }
body_of() { curl -sS -m 30 "${more[@]}" -A "$person" "$@"; }
must() { if [ "$2" = yes ]; then echo "ok      $1"; else echo "WRONG   $1"; bad=1; fi; }
has() { grep -qiE "$2" <<< "$1" && echo yes || echo no; }
bad=0
page=$(head_of "https://$site/sign-in")
must "opens for people" "$(has "$page" '^HTTP/[0-9.]+ 200')"
must "the built pages are there" "$(has "$(head_of "https://$site/build/manifest.json")" '^HTTP/[0-9.]+ 200')"
must "each page says noindex" "$(has "$page" '^x-robots-tag: noindex, nofollow')"
must "also in the page itself" "$(has "$(body_of "https://$site/sign-in")" 'name="robots" content="noindex')"
must "the cookie travels only with https" "$(has "$page" '^set-cookie: .*secure')"
for robot in 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' 'Mozilla/5.0 (compatible; bingbot/2.0)' 'GPTBot/1.2' 'ClaudeBot/1.0' 'PerplexityBot/1.0' 'Mozilla/5.0 (compatible; SomeNewbot/3.1)'; do
    answer=$(curl -sS -m 30 -o /dev/null -D - "${more[@]}" -A "$robot" "https://$site/sign-in" | tr -d '\r')
    must "no page for: $robot" "$(has "$answer" '^HTTP/[0-9.]+ 403')"
done
for card in 'facebookexternalhit/1.1' 'LinkedInBot/1.0 (compatible; Mozilla/5.0)' 'Twitterbot/1.0'; do
    must "a shared post shows its picture: $card" "$(has "$(head_of -A "$card" "https://$site/site/share/nurses-01.jpg")" '^content-type: image/jpeg')"
    must "our first page shows its words and picture: $card" "$(has "$(body_of -A "$card" "https://$site/")" 'property="og:image" content="https://[^"]*/site/cards/home.jpg"')"
    must "and nothing else for: $card" "$(has "$(head_of -A "$card" "https://$site/sign-in")" '^HTTP/[0-9.]+ 403')"
done
must "a phone called CUBOT is no robot" "$(has "$(head_of -A 'Mozilla/5.0 (Linux; Android 14; CUBOT KINGKONG 9) AppleWebKit/537.36 Chrome/143.0 Mobile Safari/537.36' "https://$site/sign-in")" '^HTTP/[0-9.]+ 200')"
must "robots.txt can be read" "$(has "$(body_of "https://$site/robots.txt")" '^User-agent: GPTBot')"
must "the team has a test code, and no code is told" "$(has "$(body_of -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"phone":"0825559099"}' "https://$site/api/v1/sign-in")" '"testCode":null')"
must "the version can be read" "$(has "$(body_of "https://$site/version.txt")" '^[0-9a-f]{7,12}$|^unknown$')"
must "http goes to https" "$(has "$(head_of "http://$site/")" '^location: https://')"
must "www goes to the site" "$(has "$(head_of "https://www.$site/")" "^location: https://$site/")"
[ "$bad" = 0 ] && echo "All is well." || { echo "Something is wrong."; exit 1; }
