#!/bin/sh
set -eu
cd "$(dirname "$0")"
project="fm-slots-$(date +%s)-$$"
compose() { docker compose --env-file /dev/null -p "$project" -f compose.yaml "$@"; }
trap 'compose down -v >&2' EXIT
if [ -z "${BENCH_PHP_IMAGE:-}" ]; then compose build scheduler >&2; fi
compose up -d --no-build db scheduler >&2
compose exec -T db sh -ec '
  for i in $(seq 1 60); do
    if mariadb -h127.0.0.1 -ubench -psynthetic bench -e "SELECT 1" >/dev/null 2>&1; then exit 0; fi
    sleep 1
  done
  exit 1'
compose exec -T scheduler php tools/benchmarks/jobs/slot-cost.php
