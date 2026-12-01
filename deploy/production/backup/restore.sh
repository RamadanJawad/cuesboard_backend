#!/usr/bin/env bash
set -Eeuo pipefail

: "${RESTIC_REPOSITORY:?Set RESTIC_REPOSITORY in .env.backup}"
: "${RESTIC_PASSWORD:?Set RESTIC_PASSWORD in .env.backup}"

snapshot="${1:-latest}"
restore_dir="/restore/$(date -u +%Y%m%dT%H%M%SZ)-$$"
mkdir -p "$restore_dir"
restic restore --no-owner "$snapshot" --target "$restore_dir"

echo "Snapshot restored to staging at: $restore_dir"
echo "Review database.sql.gz under backup-work/current and uploaded files under data/."
echo "This command does not import into MySQL or replace production volumes."
