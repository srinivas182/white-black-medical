#!/usr/bin/env bash
# The first person of HQ, and a made-up centre to try. The same once more for our automatic tests. Only made-up people.
#   sudo bash deploy/test/fill.sh 0825550001 "Your name" 0825550002 "Sunrise Clinic"
set -euo pipefail
cd "$(dirname "$0")/../.."
[ $# = 4 ] || { echo 'Say four things: phone and name of the first person of HQ, phone of the owner and name of the centre.'; exit 1; }
work="docker compose -f deploy/test/compose.yaml exec -T web php artisan"
$work hq:add "$1" "$2"
$work demo:centre "$3" "$4"
$work hq:add 0825559001 "Test Robot"
$work demo:centre 0825559002 "Robot Clinic"
echo "READY. Sign in with $1 (HQ) or $3 (centre)."
bash deploy/test/codes.sh --show | sed -n 1p
