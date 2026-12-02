#!/bin/sh
set -u

# Run once on startup, then every 20 minutes. A single process prevents overlap.
while true; do
    echo "[worker_ore] Starting ore/mineral/ice refresh and refined-value calculation at $(date -Iseconds)"
    if php artisan buyback:refresh-jita-prices --worker-ore; then
        echo "[worker_ore] Refresh and refined-value calculation completed at $(date -Iseconds)"
    else
        status=$?
        echo "[worker_ore] Refresh failed (exit ${status}); will retry at the next twenty-minute interval." >&2
    fi

    now=$(date +%s)
    delay=$((1200 - (now % 1200)))
    if [ "$delay" -eq 0 ]; then
        delay=1200
    fi
    sleep "$delay"
done
