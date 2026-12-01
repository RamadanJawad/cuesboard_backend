#!/usr/bin/env bash
set -Eeuo pipefail

interval="${BACKUP_INTERVAL_SECONDS:-86400}"
if ! [[ "$interval" =~ ^[0-9]+$ ]] || [ "$interval" -lt 3600 ]; then
    echo "BACKUP_INTERVAL_SECONDS must be an integer of at least 3600." >&2
    exit 2
fi

while true; do
    if /usr/local/bin/backup-once.sh; then
        sleep "$interval"
    else
        echo "CueArena backup failed; the worker will retry after the configured interval." >&2
        sleep 900
    fi
done
