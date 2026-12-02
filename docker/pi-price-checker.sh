#!/bin/sh
set -u

# Run once immediately on container start, then align subsequent checks to
# ten-minute wall-clock boundaries. A single process prevents overlapping runs.
while true; do
    echo "[PI Price Checker] Starting PI market-price refresh at $(date -Iseconds)"
    if php artisan buyback:refresh-jita-prices --pi; then
        echo "[PI Price Checker] PI market-price refresh completed at $(date -Iseconds)"
    else
        status=$?
        echo "[PI Price Checker] PI market-price refresh failed (exit ${status}); will retry at the next ten-minute interval." >&2
    fi

    now=$(date +%s)
    delay=$((600 - (now % 600)))
    if [ "$delay" -eq 0 ]; then
        delay=600
    fi
    sleep "$delay"
done
