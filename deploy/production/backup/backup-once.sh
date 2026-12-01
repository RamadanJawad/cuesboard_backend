#!/usr/bin/env bash
set -Eeuo pipefail

: "${RESTIC_REPOSITORY:?Set RESTIC_REPOSITORY in .env.backup}"
: "${RESTIC_PASSWORD:?Set RESTIC_PASSWORD in .env.backup}"
: "${DB_HOST:?Database host is required}"
: "${DB_DATABASE:?Database name is required}"
: "${DB_USERNAME:?Database username is required}"
: "${DB_PASSWORD:?Database password is required}"

umask 077
work_dir="/backup-work/current"
mkdir -p "$work_dir" /backup-state
exec 9>/backup-state/backup.lock
flock -n 9 || { echo "A CueArena backup is already running." >&2; exit 1; }
rm -f "$work_dir/database.sql.gz"
trap 'rm -f "$work_dir/database.sql.gz"' EXIT

export MYSQL_PWD="$DB_PASSWORD"
mariadb-dump \
    --host="$DB_HOST" \
    --port="${DB_PORT:-3306}" \
    --user="$DB_USERNAME" \
    --single-transaction \
    --routines \
    --events \
    --triggers \
    --hex-blob \
    "$DB_DATABASE" | gzip -1 > "$work_dir/database.sql.gz"
unset MYSQL_PWD

restic backup --host cuearena-production --tag cuearena \
    "$work_dir/database.sql.gz" \
    /data/public-storage \
    /data/private-storage \
    /data/public-uploads
restic forget \
    --keep-daily "${BACKUP_KEEP_DAILY:-7}" \
    --keep-weekly "${BACKUP_KEEP_WEEKLY:-5}" \
    --keep-monthly "${BACKUP_KEEP_MONTHLY:-12}" \
    --prune

date -u +%s > /backup-state/last-success
echo "CueArena database and uploaded files backed up successfully at $(date -u +%FT%TZ)."
