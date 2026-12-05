#!/bin/bash
# Runs a k6 script in Docker (no installation on Windows/WSL needed).
#
#   loadtest/run.sh baseline.js
#   loadtest/run.sh booking-start.js START_AT=2026-12-10T19:30:00+01:00 MEMBERS=50
#   BASE_URL=https://staging.fanclubs-ticketing.de SESSIONS_CSV=~/loadtest/sessions.csv \
#     BASIC_USER=staging BASIC_PASS=... loadtest/run.sh availability.js LEVELS=250,500
#
# BASE_URL      target (default: local Sail container http://laravel.test)
# SESSIONS_CSV  CSV from app:loadtest-seed (default: storage/app/private/loadtest/sessions.csv)
# BASIC_USER/BASIC_PASS, CONTROL_URL/CONTROL_USER/CONTROL_PASS: taken from the environment, never stored
# K6_IMAGE      Docker image (default grafana/k6)
set -euo pipefail

dir=$(cd "$(dirname "$0")" && pwd)
script=${1:?Skript angeben, z. B. baseline.js}
shift

csv=$(realpath "${SESSIONS_CSV:-$dir/../storage/app/private/loadtest/sessions.csv}")
[ -r "$csv" ] || { echo "Sitzungs-CSV nicht lesbar: $csv (erst app:loadtest-seed)"; exit 1; }

# local runs join the Sail network, everything else the default bridge
network=${K6_NETWORK:-}
if [ -z "$network" ]; then
    if [ -z "${BASE_URL:-}" ] && docker network inspect fanclubs-ticketing_sail >/dev/null 2>&1; then
        network=fanclubs-ticketing_sail
    else
        network=bridge
    fi
fi

args=()
for kv in "$@"; do args+=(-e "$kv"); done
[ -n "${BASE_URL:-}" ] && args+=(-e "BASE_URL=$BASE_URL")

mkdir -p "$dir/results"
exec docker run --rm -i \
    --network "$network" \
    --user "$(id -u):$(id -g)" \
    -v "$dir:/scripts" \
    -v "$(dirname "$csv"):/data:ro" \
    -e "SESSIONS=/data/$(basename "$csv")" \
    -e BASIC_USER -e BASIC_PASS -e CONTROL_URL -e CONTROL_USER -e CONTROL_PASS \
    "${args[@]}" \
    "${K6_IMAGE:-grafana/k6}" run --quiet "/scripts/$script"
