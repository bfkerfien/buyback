#!/usr/bin/env bash
set -Eeuo pipefail

cd "$(dirname "$0")"
fail() { printf 'ERROR: %s\n' "$1" >&2; exit 1; }

target="${1:-all}"
case "$target" in
  all)
    services=(worker worker_pi worker_general worker_ore worker_npc_price worker_4 worker_pi_market scheduler)
    ;;
  worker|worker_pi|worker_general|worker_ore|worker_npc_price|worker_4|worker_pi_market|scheduler)
    services=("$target")
    ;;
  *)
    fail "Unsupported worker target: $target"
    ;;
esac

git switch main || fail "Could not switch the deployment checkout to main."
git pull --ff-only origin main || fail "Could not fast-forward main. Resolve local server changes before deploying."
[[ -f .env ]] || fail "Missing .env."
command -v docker >/dev/null 2>&1 || fail "Docker is not installed or not on PATH."
docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required."
docker compose config --quiet || fail "Docker Compose configuration is invalid."

printf '\nEnsuring database and Redis are running (existing data is preserved)...\n'
docker compose up -d --wait db cache

printf '\nBuilding only the worker image...\n'
docker compose build worker_general

printf '\nUpdating only the selected worker service(s): %s\n' "${services[*]}"
docker compose up -d --no-deps --wait "${services[@]}"

printf '\nWorker deployment complete. Website containers were not rebuilt or restarted.\n'
docker compose ps "${services[@]}"
