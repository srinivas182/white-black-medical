#!/usr/bin/env bash
# The first person of HQ, and a made-up centre to try. Only made-up people.
#   sudo bash deploy/test/fill.sh 0825550001 "Your name" 0825550002 "Sunrise Clinic"
set -euo pipefail
cd "$(dirname "$0")/../.."
[ $# = 4 ] || { echo 'Say four things: phone and name of the first person of HQ, phone of the owner and name of the centre.'; exit 1; }
work="docker compose -f deploy/test/compose.yaml exec -T web php artisan"
$work hq:add "$1" "$2"
$work demo:centre "$3" "$4"
echo "READY. Sign in with $1 (HQ) or $3 (centre). The code stands on the screen."
