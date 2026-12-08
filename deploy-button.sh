#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
STATE_DIR="$ROOT/.deploy-state"
RUNS_DIR="$STATE_DIR/runs"
RUN_ID_PATTERN='^[0-9]{8}T[0-9]{6}Z-[0-9]+$'
TARGET_PATTERN='^(full|website|workers|worker|worker_pi|worker_general|worker_ore|worker_npc_price|worker_4|worker_pi_market|scheduler|discord_bot)$'

mkdir -p "$RUNS_DIR"
chmod 700 "$STATE_DIR" "$RUNS_DIR"

emit_status() {
    local run_id="$1"
    local run_dir="$RUNS_DIR/$run_id"
    local state='failed'
    local log_b64=''

    [[ -f "$run_dir/status" ]] && state="$(cat "$run_dir/status")"
    if [[ "$state" == 'running' && -f "$STATE_DIR/active/pid" ]] && ! kill -0 "$(cat "$STATE_DIR/active/pid")" 2>/dev/null; then
        state='failed'
        printf '%s\n' "$state" > "$run_dir/status"
        printf '\nDeployment runner stopped before it reported completion.\n' >> "$run_dir/log"
        rm -rf "$STATE_DIR/active"
    fi
    [[ -f "$run_dir/log" ]] && log_b64="$(tail -n 60 "$run_dir/log" | base64 | tr -d '\r\n')"
    printf 'RUN=%s\nSTATE=%s\nLOG=%s\n' "$run_id" "$state" "$log_b64"
}

run_deployment() {
    local run_id="$1"
    local target="$2"
    local run_dir="$RUNS_DIR/$run_id"
    local result=0

    printf 'running\n' > "$run_dir/status"
    printf 'Deployment target: %s\n' "$target" >> "$run_dir/log"
    case "$target" in
        full) bash "$ROOT/deploy.sh" >> "$run_dir/log" 2>&1 || result=$? ;;
        website) bash "$ROOT/deploy-website.sh" >> "$run_dir/log" 2>&1 || result=$? ;;
        workers) bash "$ROOT/deploy-workers.sh" all >> "$run_dir/log" 2>&1 || result=$? ;;
        discord_bot) bash "$ROOT/deploy-discord-bot.sh" >> "$run_dir/log" 2>&1 || result=$? ;;
        worker|worker_pi|worker_general|worker_ore|worker_npc_price|worker_4|worker_pi_market|scheduler)
            bash "$ROOT/deploy-workers.sh" "$target" >> "$run_dir/log" 2>&1 || result=$?
            ;;
        *) result=2 ;;
    esac

    if [[ "$result" -eq 0 ]]; then
        printf 'succeeded\n' > "$run_dir/status"
    else
        printf 'failed\n' > "$run_dir/status"
    fi
    if [[ -f "$STATE_DIR/active/run_id" && "$(cat "$STATE_DIR/active/run_id")" == "$run_id" ]]; then
        rm -rf "$STATE_DIR/active"
    fi
    exit "$result"
}

if [[ "${DEPLOY_BUTTON_WORKER:-}" == '1' ]]; then
    [[ "${2:-}" =~ $RUN_ID_PATTERN && "${3:-}" =~ $TARGET_PATTERN ]] || exit 2
    run_deployment "$2" "$3"
fi

case "${SSH_ORIGINAL_COMMAND:-}" in
    start|start\ *)
        target="${SSH_ORIGINAL_COMMAND#start}"
        target="${target# }"
        [[ -n "$target" ]] || target='full'
        [[ "$target" =~ $TARGET_PATTERN ]] || { printf 'ERROR=Invalid deployment target.\n'; exit 1; }
        run_id="$(date -u '+%Y%m%dT%H%M%SZ')-$$"
        if ! mkdir "$STATE_DIR/active" 2>/dev/null; then
            active_id="$(cat "$STATE_DIR/active/run_id" 2>/dev/null || true)"
            if [[ "$active_id" =~ $RUN_ID_PATTERN ]]; then
                printf 'RUN=%s\nSTATE=running\nLOG=\n' "$active_id"
                exit 0
            fi
            sleep 1
            active_id="$(cat "$STATE_DIR/active/run_id" 2>/dev/null || true)"
            [[ "$active_id" =~ $RUN_ID_PATTERN ]] || { printf 'ERROR=Deployment is already starting.\n'; exit 1; }
            printf 'RUN=%s\nSTATE=running\nLOG=\n' "$active_id"
            exit 0
        fi

        mkdir "$RUNS_DIR/$run_id"
        : > "$RUNS_DIR/$run_id/log"
        printf '%s\n' "$run_id" > "$STATE_DIR/active/run_id"
        printf '%s\n' "$run_id" > "$STATE_DIR/latest"
        printf 'running\n' > "$RUNS_DIR/$run_id/status"
        env -u SSH_ORIGINAL_COMMAND DEPLOY_BUTTON_WORKER=1 nohup "$ROOT/deploy-button.sh" run "$run_id" "$target" >/dev/null 2>&1 </dev/null &
        printf '%s\n' "$!" > "$STATE_DIR/active/pid"
        printf 'RUN=%s\nSTATE=running\nLOG=\n' "$run_id"
        ;;
    status\ latest)
        run_id="$(cat "$STATE_DIR/latest" 2>/dev/null || true)"
        if [[ "$run_id" =~ $RUN_ID_PATTERN ]]; then emit_status "$run_id"; else printf 'RUN=\nSTATE=idle\nLOG=\n'; fi
        ;;
    status\ *)
        run_id="${SSH_ORIGINAL_COMMAND#status }"
        [[ "$run_id" =~ $RUN_ID_PATTERN ]] || { printf 'ERROR=Invalid deployment status request.\n'; exit 1; }
        [[ -d "$RUNS_DIR/$run_id" ]] || { printf 'ERROR=Deployment run not found.\n'; exit 1; }
        emit_status "$run_id"
        ;;
    *)
        printf 'ERROR=Only deploy start and status requests are allowed.\n'
        exit 1
        ;;
esac
