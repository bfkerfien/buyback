#!/usr/bin/env bash
set -Eeuo pipefail

cd "$(dirname "$0")"
fail() { printf 'ERROR: %s\n' "$1" >&2; exit 1; }

git switch main || fail "Could not switch the deployment checkout to main."
git pull --ff-only origin main || fail "Could not fast-forward main. Resolve local server changes before deploying."

[[ -f .env ]] || fail "Missing .env."
command -v docker >/dev/null 2>&1 || fail "Docker is not installed or not on PATH."
docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required."
docker network inspect traefik >/dev/null 2>&1 || fail "The external Docker network 'traefik' does not exist."
docker compose config --quiet || fail "Docker Compose configuration is invalid."

printf '\nEnsuring database and Redis are running (existing data is preserved)...\n'
docker compose up -d --wait db cache

printf '\nBuilding only the website application and web server images...\n'
docker compose build app web

printf '\nApplying database migrations using the new application image...\n'
docker compose run --rm --no-deps app php artisan migrate --force

printf '\nSynchronizing worker item lists...\n'
docker compose run --rm --no-deps app php artisan buyback:sync-worker-type-lists

printf '\nVerifying the scrolling-header database table...\n'
docker compose run --rm --no-deps app php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); if (!\\Illuminate\\Support\\Facades\\Schema::hasTable("banners")) { fwrite(STDERR, "ERROR: banners was not created by the migrations.\\n"); exit(1); } echo "banners exists.\\n";'

printf '\nUpdating only the website containers...\n'
docker compose up -d --wait app web

printf '\nCaching production configuration and views...\n'
docker compose exec -T app php artisan config:cache
docker compose exec -T app php artisan view:cache

printf '\nWebsite deployment complete. Workers were not rebuilt or restarted.\n'
docker compose ps app web
