#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [[ ! -f artisan ]]; then
    echo "Error: run this script from a Buyback repository checkout." >&2
    exit 1
fi

# Git removes these tracked files during pull. This also clears any stale copies
# left behind by older/manual deployments without touching other application files.
rm -f \
    app/Http/Controllers/OperationsController.php \
    app/Services/Eve/CharacterContractVerifier.php \
    database/migrations/2026_11_12_000005_make_runner_contract_ids_unique.php

echo "Removed retired runner controller, verifier, and migration files."
php artisan optimize:clear
