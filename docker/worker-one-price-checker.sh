#!/bin/sh
set -u

# Run once immediately on container start, then align subsequent checks to
# twenty-minute wall-clock boundaries. A single process prevents overlap.
while true; do
    echo "[worker_general] Starting refresh at $(date -Iseconds)"
    if php artisan buyback:refresh-jita-prices --worker-general; then
        echo "[worker_general] Refresh completed at $(date -Iseconds)"
    else
        status=$?
        echo "[worker_general] Refresh failed (exit ${status}); will retry at the next twenty-minute interval." >&2
    fi

    now=$(date +%s)
    delay=$((1200 - (now % 1200)))
    if [ "$delay" -eq 0 ]; then
        delay=1200
    fi
    sleep "$delay"
done
