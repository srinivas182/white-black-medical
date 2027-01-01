#!/usr/bin/env bash
# One made-up person for each role, in a medical centre, a laboratory, a hospital and a shop that know each other.
# The same people once more for our automatic tests. Run it again at any time: what is there stays as it is.
#   sudo bash deploy/test/fill.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
work="docker compose -f deploy/test/compose.yaml exec -T web php -d memory_limit=512M artisan"
echo "Making the people. It takes one to three minutes."
$work demo:people
$work demo:people --robot
echo "READY. Open the site, tap Sign in, and choose a role from the list. 0825550001 is the super admin."
bash deploy/test/codes.sh --show | sed -n 1p
