#!/bin/sh
set -u

# Run once immediately on container start, then align subsequent checks to
# twenty-minute wall-clock boundaries. A single process prevents overlap.
while true; do
    echo "[Worker 1 Market Price Checker] Starting refresh at $(date -Iseconds)"
    if php artisan buyback:refresh-jita-prices --worker-one; then
        echo "[Worker 1 Market Price Checker] Refresh completed at $(date -Iseconds)"
    else
        status=$?
        echo "[Worker 1 Market Price Checker] Refresh failed (exit ${status}); will retry at the next twenty-minute interval." >&2
    fi

    now=$(date +%s)
    delay=$((1200 - (now % 1200)))
    if [ "$delay" -eq 0 ]; then
        delay=1200
    fi
    sleep "$delay"
done
