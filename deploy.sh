#!/usr/bin/env bash
set -Eeuo pipefail

cd "$(dirname "$0")"

fail() { printf 'ERROR: %s\n' "$1" >&2; exit 1; }

git switch main || fail "Could not switch the deployment checkout to main."
git pull --ff-only || fail "Could not fast-forward main. Resolve local server changes before deploying."

[[ -f .env ]] || fail "Missing .env. Copy .env.example to .env and configure it first."
chmod 600 .env
command -v docker >/dev/null 2>&1 || fail "Docker is not installed or not on PATH."
docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required."
docker network inspect traefik >/dev/null 2>&1 || fail "The external Docker network 'traefik' does not exist."

touch .deploy.env
chmod 600 .deploy.env

prepare_deploy_button_ssh() {
    local key_dir="$PWD/.deploy-button"
    local key_file="$key_dir/id_ed25519"
    local host_key_file=''
    local host_key_type=''
    local host_key_data=''
    local public_key=''
    local authorized_keys=''
    local authorized_line=''
    local temporary_env=''
    local ssh_port=22
    local host_key_target='host.docker.internal'

    command -v ssh-keygen >/dev/null 2>&1 || return 1
    [[ -n "${HOME:-}" ]] || return 1
    install -d -m 700 "$key_dir" "$HOME/.ssh" || return 1

    if [[ ! -s "$key_file" ]]; then
        ssh-keygen -q -t ed25519 -N '' -C buyback-admin-deploy -f "$key_file" || return 1
    fi
    [[ -s "$key_file" ]] || return 1
    chmod 600 "$key_file" || return 1
    if [[ ! -s "$key_file.pub" ]]; then
        ssh-keygen -y -f "$key_file" > "$key_file.pub" || return 1
    fi
    public_key="$(cat "$key_file.pub")"

    for candidate in /etc/ssh/ssh_host_ed25519_key.pub /etc/ssh/ssh_host_ecdsa_key.pub /etc/ssh/ssh_host_rsa_key.pub; do
        if [[ -r "$candidate" ]]; then
            host_key_file="$candidate"
            break
        fi
    done
    [[ -n "$host_key_file" ]] || return 1
    read -r host_key_type host_key_data _ < "$host_key_file"
    [[ -n "$host_key_type" && -n "$host_key_data" ]] || return 1

    authorized_keys="$HOME/.ssh/authorized_keys"
    touch "$authorized_keys" || return 1
    chmod 600 "$authorized_keys" || return 1
    authorized_line="command=\"$PWD/deploy-button.sh\",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty,no-user-rc $public_key"
    if ! grep -Fqx "$authorized_line" "$authorized_keys"; then
        printf '%s\n' "$authorized_line" >> "$authorized_keys" || return 1
    fi

    if [[ -n "${SSH_CONNECTION:-}" ]]; then
        read -r _ _ _ ssh_port <<< "$SSH_CONNECTION"
        [[ "$ssh_port" =~ ^[0-9]+$ ]] || ssh_port=22
    fi
    if [[ "$ssh_port" != '22' ]]; then
        host_key_target="[$host_key_target]:$ssh_port"
    fi

    temporary_env="$(mktemp .deploy.env.XXXXXX)" || return 1
    {
        printf 'DEPLOY_SSH_HOST=host.docker.internal\n'
        printf 'DEPLOY_SSH_PORT=%s\n' "$ssh_port"
        printf 'DEPLOY_SSH_USER=%s\n' "$(id -un)"
        printf 'DEPLOY_SSH_PRIVATE_KEY_B64=%s\n' "$(base64 < "$key_file" | tr -d '\r\n')"
        printf 'DEPLOY_SSH_KNOWN_HOSTS_B64=%s\n' "$(printf '%s %s %s\n' "$host_key_target" "$host_key_type" "$host_key_data" | base64 | tr -d '\r\n')"
    } > "$temporary_env" || { rm -f "$temporary_env"; return 1; }
    chmod 600 "$temporary_env" || { rm -f "$temporary_env"; return 1; }
    mv -f "$temporary_env" .deploy.env || return 1
}

if prepare_deploy_button_ssh; then
    printf '\nRestricted SSH access for the admin Deploy button is ready.\n'
else
    printf '\nWARNING: Could not configure the admin Deploy button SSH key. The regular deployment will continue, but the button will report that SSH is not configured.\n'
fi

grep -Eq '^APP_ENV=production$' .env || fail "Set APP_ENV=production in .env."
grep -Eq '^APP_DEBUG=false$' .env || fail "Set APP_DEBUG=false in .env."
grep -Eq '^APP_URL=https://[^[:space:]]+$' .env || fail "Set APP_URL to the public HTTPS URL."
grep -Eq '^APP_URL=https://buyback\.example\.com/?$' .env && fail "Replace the example APP_URL."
grep -Eq '^BUYBACK_DOMAIN=[^[:space:]]+$' .env || fail "Set BUYBACK_DOMAIN to the public hostname."
grep -Eq '^BUYBACK_DOMAIN=buyback\.example\.com$' .env && fail "Replace the example BUYBACK_DOMAIN."
grep -q 'CHANGE_ME' .env && fail "Replace all CHANGE_ME database password placeholders in .env."
grep -Eq '^DB_PASSWORD=$' .env && fail "Set a strong DB_PASSWORD in .env."
grep -Eq '^DB_ROOT_PASSWORD=$' .env && fail "Set a strong DB_ROOT_PASSWORD in .env."
grep -Eq '^EVE_CLIENT_ID=.+$' .env || fail "Set EVE_CLIENT_ID in .env."
grep -Eq '^EVE_CLIENT_SECRET=.+$' .env || fail "Set EVE_CLIENT_SECRET in .env."
grep -Eq '^EVE_CALLBACK_URL=https://[^[:space:]]+/auth/eve/callback$' .env || fail "Set EVE_CALLBACK_URL to the exact public /auth/eve/callback URL."
grep -Eq '^EVE_CALLBACK_URL=https://buyback\.example\.com/' .env && fail "Replace the example EVE_CALLBACK_URL."
grep -Eq '^BUYBACK_ADMIN_CHARACTER_IDS=[0-9]+(,[0-9]+)*$' .env || fail "Set comma-separated numeric EVE character IDs in BUYBACK_ADMIN_CHARACTER_IDS."
grep -Eq '^EVE_USER_AGENT=.+$' .env || fail "Set EVE_USER_AGENT with a real contact address."
grep -q 'contact@example.com' .env && fail "Replace the placeholder EVE_USER_AGENT contact address."
grep -Eq '^EVE_ESI_COMPATIBILITY_DATE=[0-9]{4}-[0-9]{2}-[0-9]{2}$' .env || fail "Set EVE_ESI_COMPATIBILITY_DATE in YYYY-MM-DD format."
grep -Eq '^EVE_SCOPES=.*esi-contracts\.read_character_contracts\.v1' .env || fail "EVE_SCOPES must include esi-contracts.read_character_contracts.v1."
grep -Eq '^SESSION_DRIVER=redis$' .env || fail "Set SESSION_DRIVER=redis."
grep -Eq '^SESSION_SECURE_COOKIE=true$' .env || fail "Set SESSION_SECURE_COOKIE=true for HTTPS-only sessions."

mkdir -p data
docker compose config --quiet

printf '\nBuilding Buyback containers...\n'
docker compose build --pull

printf '\nStarting database and Redis...\n'
docker compose up -d --wait db cache

if grep -Eq '^APP_KEY=$' .env; then
    printf '\nGenerating Laravel encryption key...\n'
    key="$(docker compose run --rm --no-deps app php artisan key:generate --show --no-ansi | awk '/^base64:/{print; exit}')"
    [[ "$key" == base64:* ]] || fail "Laravel did not return a valid APP_KEY."
    sed -i "s|^APP_KEY=.*|APP_KEY=$key|" .env
fi

printf '\nApplying database migrations before starting application traffic...\n'
docker compose run --rm --no-deps app php artisan migrate --force

printf '\nSynchronizing dedicated worker item lists...\n'
docker compose run --rm --no-deps app php artisan buyback:sync-worker-type-lists

printf '\nVerifying the scrolling-header database table...\n'
docker compose run --rm --no-deps app php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); if (!\Illuminate\Support\Facades\Schema::hasTable("banners")) { fwrite(STDERR, "ERROR: banners was not created by the migrations.\n"); exit(1); } echo "banners exists.\n";'

printf '\nStarting application, web server, queue worker, worker_general, worker_pi, worker_pi_market, worker_ore, worker_4, and scheduler...\n'
docker compose up -d --wait --scale worker=1

printf '\\nRemoving retired worker containers from previous Compose layouts...\\n'
# Remove only known legacy worker containers after the current Compose services
# are healthy. Do not use --remove-orphans: phpMyAdmin is intentionally kept.
legacy_worker_containers=(
    buyback-pi-price-checker-1
    buyback-market-price-checker-1
    buyback-worker-pi-1
    buyback-worker-prices-1
    buyback-worker-special-1
)
for container in "${legacy_worker_containers[@]}"; do
    if docker container inspect "$container" >/dev/null 2>&1; then
        printf 'Removing retired container: %s\\n' "$container"
        docker rm -f "$container" >/dev/null
    fi
done

printf '\\nCaching production configuration and views...\\n'
docker compose exec -T app php artisan config:cache
docker compose exec -T app php artisan view:cache

printf '\nDeployment containers:\n'
docker compose ps

printf '\nBuyback is running. Place the complete CCP SDE JSONL files (including planetSchematics.jsonl) in ./data, then run:\n'
printf '  docker compose exec -T app php artisan buyback:repair-catalog /var/www/html/data\n'
printf '  docker compose exec -T app php artisan buyback:import-type-materials /var/www/html/data/typeMaterials.jsonl\n'
printf '  docker compose exec -T app php artisan buyback:refresh-jita-prices --all\n'
