#!/bin/sh
set -u

# Run once on startup, then every 5 minutes. A single process prevents overlap.
interval=300
while true; do
    echo "[worker_ore] Starting ore/mineral/ice refresh and refined-value calculation at $(date -Iseconds)"
    if php artisan buyback:refresh-jita-prices --worker-ore; then
        echo "[worker_ore] Refresh and refined-value calculation completed at $(date -Iseconds)"
    else
        status=$?
        echo "[worker_ore] Refresh failed (exit ${status}); will retry at the next five-minute interval." >&2
    fi

    now=$(date +%s)
    delay=$((interval - (now % interval)))
    if [ "$delay" -eq 0 ]; then
        delay=$interval
    fi
    sleep "$delay"
done
