#!/bin/sh
set -u

# Check once per hour; the artisan command enforces a strict 24-hour success interval.
while true; do
    echo "[worker_npc_price] Checking daily Overseer effects refresh at $(date -Iseconds)"
    if php artisan buyback:refresh-jita-prices --worker-npc-price; then
        echo "[worker_npc_price] Daily refresh check completed at $(date -Iseconds)"
    else
        status=$?
        echo "[worker_npc_price] Refresh failed (exit ${status}); will retry in one hour." >&2
    fi
    sleep 3600
done
