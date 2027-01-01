#!/usr/bin/env bash
# The two test codes: one for the team, one for the accounts of our automatic tests (082 555 9000 to 9099).
# They open only this test system with made-up people.
#   sudo bash deploy/test/codes.sh            new codes, and the site starts again with them
#   sudo bash deploy/test/codes.sh --show     says which ones count
#   sudo bash deploy/test/codes.sh --set 246810 'the password'   a code and a password for the team, easy to remember
#   sudo bash deploy/test/codes.sh --missing  makes only what is not there yet, and starts nothing
set -euo pipefail
cd "$(dirname "$0")/../.."
file=/etc/bwm/app.env
six() { printf '%06d' "$(($(od -An -N4 -tu4 /dev/urandom) % 1000000))"; }
value() { sed -n "s/^$1=//p" "$file"; }
set_code() { sed -i "/^$1=/d" "$file"; echo "$1=$2" >> "$file"; }
case "${1:-}" in
    --show) ;;
    --missing) for k in PLATFORM_TEST_CODE PLATFORM_ROBOT_CODE; do [ -n "$(value $k)" ] || set_code $k "$(six)"; done ;;
    --set)
        # A code and a password that the team can remember. Of the password only its fingerprint stays here.
        [[ "${2:-}" =~ ^[0-9]{6}$ ]] && [ -n "${3:-}" ] || { echo "Say the six numbers and the password: codes.sh --set 246810 'the password'"; exit 1; }
        set_code PLATFORM_TEST_CODE "$2"; set_code PLATFORM_TEST_PASSWORD_SHA256 "$(printf %s "$3" | sha256sum | cut -d' ' -f1)"
        docker compose -f deploy/test/compose.yaml up -d --force-recreate --wait --wait-timeout 240 web worker clock > /dev/null 2>&1 ;;
    *)
        set_code PLATFORM_TEST_CODE "$(six)"; set_code PLATFORM_ROBOT_CODE "$(six)"
        docker compose -f deploy/test/compose.yaml up -d --force-recreate --wait --wait-timeout 240 web worker clock > /dev/null 2>&1 ;;
esac
echo "Test code of the team:   $(value PLATFORM_TEST_CODE)"
echo "Password of the team:   $([ -n "$(value PLATFORM_TEST_PASSWORD_SHA256)" ] && echo "is set, and asked after the code" || echo "none")"
echo "Code of the tests:       $(value PLATFORM_ROBOT_CODE)   (only for GitHub, Secrets, BWM_ROBOT_CODE)"
