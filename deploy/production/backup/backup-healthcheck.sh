#!/usr/bin/env bash
set -Eeuo pipefail

marker=/backup-state/last-success
[ -s "$marker" ] || exit 1
last_success="$(cat "$marker")"
[[ "$last_success" =~ ^[0-9]+$ ]] || exit 1
now="$(date -u +%s)"
age=$((now - last_success))
[ "$age" -ge 0 ] && [ "$age" -le 129600 ]
