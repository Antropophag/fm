#!/usr/bin/env bash
# Exercise the nightly policy with the same pinned scanner used by CI.
set -euo pipefail
scanner=$1
config=$2
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
mkdir -p "$work/tree/app/YiiRuntime/Assets"
cd "$work/tree"
path=app/YiiRuntime/Assets/otiz.js
# The approved storage key must match only in its original file. A different
# value on the very next line must still trigger the default generic rule.
printf "const pendingKey='%s'\n" fm2.otiz.financial.pending > "$path"
cp "$path" other.js
printf "const pendingKey='%s'\n" "$(openssl rand -hex 32)" >> "$path"
status=0
"$scanner" dir --config "$config" --redact=100 --ignore-gitleaks-allow --no-banner \
  --log-level=error --exit-code=42 --report-path="$work/result.json" . || status=$?
[[ $status == 42 ]]
jq -e --arg path "$path" '
  map([.File, .StartLine, .RuleID]) | sort ==
  [[$path, 2, "generic-api-key"], ["other.js", 1, "generic-api-key"]]
' "$work/result.json" >/dev/null
