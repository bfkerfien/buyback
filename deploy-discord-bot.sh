#!/usr/bin/env bash
set -Eeuo pipefail

cd "$(dirname "$0")"
fail() { printf 'ERROR: %s\n' "$1" >&2; exit 1; }

git switch main || fail "Could not switch the deployment checkout to main."
git pull --ff-only origin main || fail "Could not fast-forward main. Resolve local server changes before deploying."
[[ -f .env ]] || fail "Missing .env."
grep -Eq '^DISCORD_BOT_TOKEN=.+$' .env || fail "Set DISCORD_BOT_TOKEN in .env before deploying the Discord bot."
command -v docker >/dev/null 2>&1 || fail "Docker is not installed or not on PATH."
docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required."
docker compose config --quiet || fail "Docker Compose configuration is invalid."

printf '\nEnsuring the Buyback database is running...\n'
docker compose up -d --wait db

printf '\nBuilding the dedicated Discord bot image...\n'
docker compose build discord_bot

printf '\nRestarting only the Discord bot service...\n'
docker compose up -d --no-deps --wait discord_bot

printf '\nDiscord bot deployment complete. Website and worker containers were not restarted.\n'
docker compose ps discord_bot
