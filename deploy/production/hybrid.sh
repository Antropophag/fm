#!/usr/bin/env bash
# Sourced by manage. Only release identity may differ between slot configurations.
hybrid_config_hash(){
  grep -Ev '^FMONITOR_(SOURCE_REVISION|RUNTIME_IMAGE|APPLICATION_IMAGE_ID)=' "$1" | sha256sum | awk '{print $1}'
}

# Compare the two already validated configurations without printing secrets.
# Only a mode-only change may replace the live PHP probe with a stopped check.
hybrid_history_change(){
  python3 -I - "$1" "$2" <<'PY'
import pathlib, sys

def split(path):
    lines = pathlib.Path(path).read_bytes().split(b'\n')
    prefix = b'FMONITOR_INSPECTION_WRITE_MODE='
    modes = [line[len(prefix):] for line in lines if line.startswith(prefix)]
    if len(modes) > 1:
        sys.exit(1)
    mode = modes[0] if modes else b'direct'
    if mode[:1] in (b'"', b"'") and mode[-1:] == mode[:1]:
        mode = mode[1:-1]
    if mode not in (b'direct', b'atomic'):
        sys.exit(1)
    return mode, [line for line in lines if not line.startswith(prefix)]

old, before = split(sys.argv[1])
new, after = split(sys.argv[2])
if old != new and before != after:
    sys.exit(1)
print('ordinary' if old == new else 'switch')
PY
}

hybrid_history_stopped(){
  local router
  [[ $PHASE == stable ]] && hybrid_quiet || fail history-writers
  router=$(dc ps -q router) || fail route
  [[ -n $router && $(docker inspect --format '{{.Image}} {{.State.Status}}' "$router") == "$ROUTER_IMAGE running" ]] || fail route
  dc exec -T router nginx -t -c /route/nginx.conf >/dev/null 2>&1 || fail route
}

hybrid_policy(){
  [[ -n ${HD:-} ]] && nightly_verify "$HD/nightly"
}

hybrid_mode(){
  MODE=maintenance
  if [[ $1 != compatible && $1 != automatic && $1 != verified-v2 ]]; then
    MODE_REASON=${COMPATIBILITY_REASON:-unknown}
  elif [[ $2 != unchanged ]]; then
    MODE_REASON=config
  elif hybrid_policy "$3" "$4"; then
    MODE=fast
    MODE_REASON=$1
  else
    MODE_REASON=nightly-unverified
  fi
}

hybrid_capacity(){
  # Admission floors, not an estimate of peak load. Unknown is not free space.
  [[ $1 =~ ^[0-9]{1,14}$ && $2 =~ ^[0-9]{1,14}$ ]] && (( 10#$1 >= 524288 && 10#$2 >= 2097152 ))
}

hybrid_preflight(){
  local service=$1 memory disk
  [[ -w $FMONITOR_DEPLOY_STATE_DIR && -O $FMONITOR_DEPLOY_STATE_DIR ]] || fail installation
  verify_receipt_images
  memory=$(dc exec -T "$service" awk '/^MemAvailable:/{print $2}' /proc/meminfo) || fail memory
  disk=$(dc exec -T "$service" df -Pk /tmp | awk 'END{print $4}') || fail disk
  hybrid_capacity "$memory" "$disk" || fail capacity
}

hybrid_audit(){
  local actor=${GITLAB_USER_ID:-$(id -u)}
  [[ $actor =~ ^[0-9]+$ ]] || actor=unknown
  printf '%s actor=%s generation=%s active=%s phase=%s event=%s blue=%s green=%s\n' \
    "$(date -u +%FT%TZ)" "$actor" "$GEN" "$ACTIVE" "$PHASE" "$1" "$BLUE_IMAGE" "$GREEN_IMAGE" >>"$HD/history"
}

hybrid_save(){
  PHASE=$1
  (umask 077; printf '%s %s %s %s %s %s %s\n' "$GEN" "$PHASE" "$ACTIVE" "$BLUE_IMAGE" "$GREEN_IMAGE" "$ROUTER_IMAGE" "$RETURNABLE" >"$HD/slots.new") || fail slots
  mv "$HD/slots.new" "$HD/slots" || fail slots
  hybrid_audit "$PHASE"
}

hybrid_select(){
  if [[ $ACTIVE == blue ]]; then PREFIX=; OTHER=green; NEXT=green-; LIVE=$BLUE_IMAGE; CANDIDATE=$GREEN_IMAGE
  else PREFIX=green-; OTHER=blue; NEXT=; LIVE=$GREEN_IMAGE; CANDIDATE=$BLUE_IMAGE; fi
}

hybrid_load(){
  HD=$FMONITOR_DEPLOY_STATE_DIR
  [[ ! -L $HD/slots ]] || fail slots
  if [[ ! -e $HD/slots ]]; then
    [[ ! -e $HD/route && ! -L $HD/route ]] || fail missing-slots
    return 0
  fi
  regular_private "$HD/slots" || fail slots
  read -r GEN PHASE ACTIVE BLUE_IMAGE GREEN_IMAGE ROUTER_IMAGE RETURNABLE <"$HD/slots" || fail slots
  [[ $GEN =~ ^[1-9][0-9]{0,15}$ && $ACTIVE =~ ^(blue|green)$ && $RETURNABLE =~ ^(yes|no)$ ]] || fail slots
  local id
  for id in "$BLUE_IMAGE" "$GREEN_IMAGE" "$ROUTER_IMAGE"; do [[ $id =~ ^sha256:[0-9a-f]{64}$ ]] || fail slots; done
  export BLUE_IMAGE GREEN_IMAGE ROUTER_IMAGE
  HYBRID=true; hybrid_select
  case $VERB in deploy|restore|hybrid-enable) fail slots;; esac
  [[ $PHASE == stable || $VERB == resume-update ]] || fail interrupted-switch
  if [[ $PHASE == stable ]]; then
    grep -qx "image_id=$LIVE" "$HD/installed" || fail slots
    # Only revocation: no router access or writer startup, even if its route is lost.
    if [[ $VERB == inspection-history && ${HISTORY_ACTION:-} == recover ]]; then return 0; fi
    [[ -d $HD/route && ! -L $HD/route && ! -L $HD/route/active.conf ]] || fail route
    [[ $(<"$HD/route/active.conf") == "set \$backend ${PREFIX}web;" ]] || fail route
  fi
}

hybrid_route(){
  printf 'set $backend %sweb;\n' "$1" >"$HD/route/new.conf" || return 1
  chmod 644 "$HD/route/new.conf" && mv "$HD/route/new.conf" "$HD/route/active.conf"
}

hybrid_probe(){
  local prefix=$1 expected=$2 service id
  for service in "${prefix}php" "${prefix}web"; do
    id=$(dc ps -q "$service") || return 1
    [[ -n $id && $(docker inspect --format '{{.Image}} {{.State.Health.Status}}' "$id") == "$expected healthy" ]] || return 1
  done
  # Drain both probes to EOF: grep -q can cause SIGPIPE upstream under pipefail.
  dc exec -T "${prefix}web" curl -fsS -H "Host: $FMONITOR_TRUSTED_REQUEST_HOST" --max-time 8 http://127.0.0.1:8080/health/ready | grep '"ok":true' >/dev/null
}

hybrid_public(){
  curl -fsS --noproxy '*' --max-time 8 -D - -o /dev/null -H "Host: $FMONITOR_TRUSTED_REQUEST_HOST" "http://127.0.0.1:$FMONITOR_HTTP_PORT/health/ready" | tr -d '\r' | grep -ix "X-FM-Slot: ${1}web" >/dev/null
}

hybrid_health(){ hybrid_probe "$PREFIX" "$LIVE" && hybrid_public "$PREFIX"; }

hybrid_check_active(){
  grep -qx "image_id=$LIVE" "$HD/installed" || fail slots
  grep -Fxq "set \$backend ${PREFIX}web;" "$HD/route/active.conf" || fail route
  hybrid_health || fail route
}

hybrid_reload(){
  local attempt
  hybrid_route "$1" || return 1
  dc exec -T router nginx -t -c /route/nginx.conf || return 1
  dc exec -T router nginx -s reload -c /route/nginx.conf || return 1
  for ((attempt=0; attempt<20; attempt++)); do
    if hybrid_public "$1" 2>/dev/null; then return 0; fi
    sleep .25
  done
  return 1
}

hybrid_quiet(){
  local running
  running=$(docker ps --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME" --format '{{.Label "com.docker.compose.service"}} {{.Label "com.docker.compose.oneoff"}}') || return 1
  ! grep -Eiv '^((db|router) false)?$' <<<"$running" >/dev/null
}

hybrid_jobs(){
  if [[ $FMONITOR_JOBS_ENABLED == true ]]; then
    local services=(jobs-worker jobs-scheduler)
    if [[ ${FMONITOR_JOBS_MODE:-single} == split ]]; then services+=(jobs-mail); fi
    dc --profile jobs --profile mail up -d --wait --no-deps "${services[@]}" || return 1
  fi
  jobs_healthy
}

hybrid_attest(){
  # Refuse legacy images before runtime-check can invalidate their shared marker.
  dc run --rm --no-deps -T --entrypoint sh "${1}php" -ec '
    php -r '\''require "app/autoload.php"; $config=FMonitor2\Runtime\RuntimeConfiguration::fromEnvironment(getenv());
      if ($config->value("FMONITOR_READINESS_SCOPE") !== "build") exit(1);'\''
    exec php bin/fmonitor2-runtime-check.php' >/dev/null
}

hybrid_start(){
  if ! hybrid_health 2>/dev/null; then hybrid_attest "$PREFIX" || return 1; fi
  # Reserve the upstream address before starting dynamically addressed services.
  if [[ -n ${FMONITOR_ROUTER_IPV4:-} ]]; then
    dc up -d --no-deps --wait router || return 1
  fi
  dc up -d --wait "${PREFIX}php" "${PREFIX}web" router || return 1
  # Container health can precede Docker DNS convergence after recreation.
  # Do not start writers until both the exact image and routed slot agree.
  hybrid_wait_started && hybrid_jobs
}

hybrid_wait_started(){
  local attempt
  for ((attempt=0; attempt<10; attempt++)); do
    if hybrid_health; then return 0; fi
    sleep .5
  done
  note 'HTTP slot did not become ready after startup.' >&2
  return 1
}

hybrid_resume_services(){
  (($#)) || return 0
  # The PHP addresses can change after stop. Start in dependency order and
  # refresh the router's resolver cache before checking the shared endpoint.
  dc --profile jobs --profile mail up -d --wait "$@" || return 1
  hybrid_reload "$PREFIX" && hybrid_health
}

hybrid_enable(){
  lock; prereq; installed; installed_image; health
  hybrid_preflight php
  IMAGE_ID=$(sed -n 's/^image_id=//p' "$HD/installed")
  export BLUE_IMAGE=$IMAGE_ID GREEN_IMAGE=$IMAGE_ID ROUTER_IMAGE=$IMAGE_ID
  GEN=1; ACTIVE=blue; RETURNABLE=no; hybrid_select
  [[ ! -e $HD/route && ! -L $HD/route ]] || fail route
  mkdir -m 755 "$HD/route"
  trap 'if [[ ! -e $HD/slots ]]; then mv "$HD/route" "$HD/route.failed.$$"; fi; rmdir "$LOCK" 2>/dev/null || true' EXIT
  install -m 644 "$ROOT/deploy/production/router.conf" "$HD/route/nginx.conf"
  hybrid_route ''
  HYBRID=true; dc config -q
  hybrid_attest '' || fail unsupported-image
  HYBRID=false
  backup_core "$FMONITOR_BACKUP_ROOT/hybrid-$(date -u +%Y%m%dT%H%M%SZ)-$$" true
  hybrid_quiet || fail writers
  hybrid_save enabling; HYBRID=true
  if hybrid_start; then hybrid_save stable; else hybrid_legacy; return 1; fi
}

hybrid_legacy(){
  dc stop router || return 1
  dc rm -f router || return 1
  HYBRID=false
  start_services || return 1
  hybrid_audit legacy-restored
  rm "$HD/slots"
  if [[ $VERB != hybrid-enable ]]; then mv "$HD/route" "$HD/route.failed.$$"; fi
}

hybrid_maintenance(){
  RETURNABLE=no; GEN=$((GEN+1))
  if [[ $ACTIVE == blue ]]; then BLUE_IMAGE=$IMAGE_ID; else GREEN_IMAGE=$IMAGE_ID; fi
  hybrid_select; hybrid_save stable
}

hybrid_choose(){
  local compatibility=unknown config=changed
  [[ $(sha256sum "$HD/installed.env" | awk '{print $1}') == "$3" ]] || fail installation
  if [[ $3 == "$4" ]] || [[ $(hybrid_config_hash "$HD/installed.env") == "$(hybrid_config_hash "$ENV_FILE")" ]]; then config=unchanged; fi
  if hybrid_compatible "$1" "$2"; then
    compatibility=$COMPATIBILITY
  elif [[ $COMPATIBILITY_REASON == runtime-changed && $config == unchanged ]]; then
    local result
    if result=$(python3 -I "$ROOT/deploy/production/pair-observer.py" "$1" "$2" "$FMONITOR_DATABASE_IMAGE_ID") &&
       [[ $result == "verified-v2 $1 $2 $FMONITOR_DATABASE_IMAGE_ID" ]]; then
      if [[ ${PAIR_SCOPE:-no} == yes ]] && hybrid_pair_record save "$1" "$2"; then
        COMPATIBILITY=verified-v2; compatibility=$COMPATIBILITY
      else
        note 'Pair sample passed without admission (uncovered change or unavailable record).'
      fi
    else
      note 'Pair contracts unverified; maintenance required.'
    fi
  fi
  hybrid_mode "$compatibility" "$config" "$1" "$2"
  note "Deployment mode=$MODE compatibility=$compatibility config=$config reason=$MODE_REASON changes=$CHANGES"
  hybrid_audit "mode=$MODE,compatibility=$compatibility,config=$config,reason=$MODE_REASON,changes=$CHANGES,target=$2"
}

# Only a reverse transition can consume a local record. Normal updates always
# execute both versions. Bind the record to the two immutable images, database,
# installation, exact verifier and slot generation; never rerun a load test while
# recovering from a failed public cutover.
hybrid_pair_record(){
  local action=$1 first=$2 second=$3 db policy key record tmp generation
  [[ $first =~ ^sha256:[0-9a-f]{64}$ && $second =~ ^sha256:[0-9a-f]{64}$ && $GEN =~ ^[0-9]+$ ]] || return 1
  if [[ $first > $second ]]; then first=$3; second=$2; fi
  db=$(sed -n 's/^database_image_id=//p' "$HD/installed") || return 1
  [[ $db =~ ^sha256:[0-9a-f]{64}$ ]] || return 1
  policy=$(cd "$ROOT/deploy/production" && sha256sum compatibility.php pair-probe.php pair-observer.py hybrid.sh) || return 1
  key=$(printf '%s\n' "$first" "$second" "$db" "$policy" | sha256sum | cut -d' ' -f1) || return 1
  [[ $key =~ ^[0-9a-f]{64}$ ]] || return 1
  record=$HD/pair-v2-$key
  if [[ $action == save ]]; then
    [[ $db == "$FMONITOR_DATABASE_IMAGE_ID" ]] || return 1
    tmp=$(mktemp "$HD/.pair.XXXXXXXX") || return 1
    printf '%s %s\n' "$key" "$GEN" >"$tmp" && mv -f "$tmp" "$record" || return 1
  else
    regular_private "$record" && [[ -O $record ]] || return 1
    generation=$(cat "$record") || return 1
    [[ $generation == "$key $GEN" || $generation == "$key $((GEN-1))" ]] || return 1
  fi
}

# Compare the actual images (not the runner checkout). A review can never
# override a changed migration catalogue, schema or recovery implementation.
hybrid_schema(){
  docker run --rm --network none --read-only --entrypoint sh "$1" -ec '
    test -s app/InstallationProcess/ProductionPilotMigrationCatalogue.php
    test -s app/RuntimeRestore/RuntimeRecovery.php
    find app -type f \( -iname "*migration*" -o -iname "*schema*" -o -path "app/RuntimeRestore/*" \) -print0 |
      sort -z | xargs -0 sha256sum' | sha256sum | awk '{print $1}'
}

hybrid_fingerprint(){
  local platform digest
  platform=$(docker image inspect --format '{{.Os}}/{{.Architecture}} {{json .Config.User}} {{json .Config.WorkingDir}} {{json .Config.Entrypoint}} {{json .Config.Env}}' "$1" | sha256sum | awk '{print $1}') || return 1
  digest=$(docker run --rm --network none --read-only -i --entrypoint php "$1" -n -- --groups <"$ROOT/deploy/production/compatibility.php") || return 1
  [[ $digest =~ ^[0-9a-f]{64}(:[0-9a-f]{64}){9}$ && $platform =~ ^[0-9a-f]{64}$ ]] || return 1
  printf '%s:%s\n' "$platform" "$digest"
}

hybrid_changes(){
  local -a before after names=(platform runtime jobs views js php dependencies environment other report-filter)
  local i
  IFS=: read -r -a before <<<"$1"
  IFS=: read -r -a after <<<"$2"
  CHANGES=''
  for i in 0 2 3 4 5 6 7 8 9; do
    if [[ ${before[i]:-} != "${after[i]:-}" ]]; then CHANGES+=${CHANGES:++}${names[i]}; fi
  done
  CHANGES=${CHANGES:-runtime}
}

hybrid_compatible(){
  local left right schema pairs previous candidate
  COMPATIBILITY=unknown
  PAIR_SCOPE=no
  COMPATIBILITY_REASON=identity
  CHANGES=unchecked
  [[ $1 =~ ^sha256:[0-9a-f]{64}$ && $2 =~ ^sha256:[0-9a-f]{64}$ && $1 != "$2" ]] || return 1
  pairs=$HD/compatible-sources
  left=$(docker image inspect "$1" --format '{{index .Config.Labels "org.opencontainers.image.revision"}}') || return 1
  right=$(docker image inspect "$2" --format '{{index .Config.Labels "org.opencontainers.image.revision"}}') || return 1
  [[ $left =~ ^[0-9a-f]{40}$ && $right =~ ^[0-9a-f]{40}$ && $left != "$right" ]] || return 1
  COMPATIBILITY_REASON=schema-unverified
  schema=$(hybrid_schema "$1") || return 1
  local target_schema
  target_schema=$(hybrid_schema "$2") || return 1
  [[ $schema =~ ^[0-9a-f]{64}$ && $target_schema =~ ^[0-9a-f]{64}$ ]] || return 1
  if [[ $target_schema != "$schema" ]]; then
    COMPATIBILITY_REASON=schema-changed
    CHANGES=schema
    return 1
  fi
  COMPATIBILITY_REASON=fingerprint-unverified
  if previous=$(hybrid_fingerprint "$1") && candidate=$(hybrid_fingerprint "$2") && [[ -n $previous && -n $candidate ]]; then
    if [[ $previous == "$candidate" ]]; then
      COMPATIBILITY=automatic
      CHANGES=none
      return 0
    fi
    hybrid_changes "$previous" "$candidate"
    COMPATIBILITY_REASON=runtime-changed
    if [[ $previous =~ ^[0-9a-f]{64}(:[0-9a-f]{64}){10}$ && $candidate =~ ^[0-9a-f]{64}(:[0-9a-f]{64}){10}$ &&
          ${previous%%:*} == "${candidate%%:*}" && ${previous##*:} == "${candidate##*:}" &&
          $CHANGES =~ ^(views|js|report-filter)(\+(views|js|report-filter))*$ ]]; then
      PAIR_SCOPE=yes
      if [[ ${3:-} == reverse ]] && hybrid_pair_record check "$1" "$2"; then
        COMPATIBILITY=verified-v2
        return 0
      fi
    fi
  fi
  # The existing explicit review path remains available for non-cosmetic changes.
  regular_private "$pairs" && [[ -O $pairs ]] || return 1
  grep -Fxq -e "$left $right" -e "$right $left" "$pairs" || return 1
  COMPATIBILITY=compatible
}

hybrid_no_oneoffs(){
  local oneoffs
  oneoffs=$(docker ps --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME" --format '{{.Label "com.docker.compose.oneoff"}}') || return 1
  ! grep -Eiv '^(false)?$' <<<"$oneoffs" >/dev/null
}

drain_control(){
  # The host already needs Python for backup rotation; macOS lacks GNU timeout.
  python3 -c 'import subprocess,sys; sys.exit(subprocess.run(sys.argv[1:], timeout=8).returncode)' docker exec "$1" php -r '
    require "app/Jobs/JobDrain.php";
    echo (new FMonitor2\Jobs\JobDrain())->control($argv[1], $argv[2]);' "$2" "$3"
}

# Pin the consumers, including the previous mail topology, before stopping anyone.
drain_inventory(){
  local ids
  ids=$(dc ps --all --status running --status restarting --status paused -q jobs-scheduler jobs-worker jobs-mail) || return 1
  if [[ -n $ids ]]; then
    docker inspect --format '{{.Id}}:{{.State.StartedAt}}' $ids | LC_ALL=C sort || return 1
  fi
}

drain_jobs() (
  local owner ids current id status busy start=$SECONDS report=0 elapsed
  hybrid_no_oneoffs || exit 1
  ids=$(drain_inventory) || exit 1
  [[ -n $ids ]] || exit 0
  owner=$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n') || exit 1
  trap 'for id in $ids; do drain_control "${id%%:*}" cancel "$owner" >/dev/null || :; done' EXIT
  trap 'exit 1' INT TERM HUP
  while :; do
    busy=0
    for id in $ids; do
      status=$(drain_control "${id%%:*}" poll "$owner") || exit 1
      case $status in idle) ;; waiting) busy=$((busy+1));; *) exit 1;; esac
    done
    elapsed=$((SECONDS-start))
    if (( elapsed >= 300 )); then note 'Drain timeout; services not stopped.' >&2; exit 1; fi
    if (( busy == 0 )); then
      hybrid_no_oneoffs || exit 1
      current=$(drain_inventory) || exit 1
      [[ $current == "$ids" ]] || exit 1
      trap - EXIT
      exit 0
    fi
    if (( elapsed >= report )); then
      note "Waiting for background processes: $busy; ${elapsed}s/300s" >&2
      report=$((elapsed+15))
    fi
    sleep 2 || exit 1
  done
)

hybrid_stop_jobs(){
  local service id
  drain_jobs || return 1
  for service in jobs-scheduler jobs-worker jobs-mail; do
    id=$(dc ps -q "$service") || return 1
    [[ -n $id ]] || continue
    dc stop -t 90 "$service" || return 1
    [[ $(docker inspect --format '{{.State.Status}}:{{.State.ExitCode}}' "$id") == exited:0 ]] || return 1
  done
}

hybrid_snapshot(){
  cp "$HD/installed" "$HD/$ACTIVE.receipt"
  cp "$HD/installed.env" "$HD/$ACTIVE.env"
  chmod 600 "$HD/$ACTIVE.receipt" "$HD/$ACTIVE.env"
}

hybrid_use(){
  local file=$HD/$1.receipt id=$2
  grep -qx "image_id=$id" "$file" || return 1
  grep -qx "config_hash=$(sha256sum "$HD/$1.env" | awk '{print $1}')" "$file" || return 1
  FMONITOR_RUNTIME_IMAGE=$(sed -n 's/^image=//p' "$file") || return 1
  FMONITOR_SOURCE_REVISION=$(sed -n 's/^source=//p' "$file") || return 1
  [[ $(docker image inspect "$FMONITOR_RUNTIME_IMAGE" --format '{{.Id}}') == "$id" ]] || return 1
  [[ $(docker image inspect "$id" --format '{{index .Config.Labels "org.opencontainers.image.revision"}}') == "$FMONITOR_SOURCE_REVISION" ]] || return 1
  export FMONITOR_RUNTIME_IMAGE FMONITOR_SOURCE_REVISION
}

hybrid_commit(){
  local slot=$1 suffix
  for suffix in env receipt; do
    local target=$HD/installed
    if [[ $suffix == env ]]; then target=$HD/installed.env; fi
    cp "$HD/$slot.$suffix" "$target.tmp" && mv "$target.tmp" "$target" || return 1
  done
  ACTIVE=$slot; GEN=$((GEN+1)); hybrid_select; hybrid_save stable
}

hybrid_return(){
  hybrid_save returning
  hybrid_compatible "$CANDIDATE" "$LIVE" reverse || return 1
  hybrid_use "$ACTIVE" "$LIVE" && hybrid_probe "$PREFIX" "$LIVE" || return 1
  hybrid_stop_jobs && hybrid_reload "$PREFIX" && hybrid_jobs && hybrid_health || return 1
  RETURNABLE=no; hybrid_commit "$ACTIVE" || return 1
  hybrid_audit reverted
}

hybrid_promote(){
  hybrid_use "$OTHER" "$CANDIDATE" || return 1
  hybrid_probe "$NEXT" "$CANDIDATE" || return 1
  hybrid_check_active
  hybrid_stop_jobs || { hybrid_audit jobs-stop-failed; return 1; }
  hybrid_save switching
  if ! hybrid_reload "$NEXT" || ! hybrid_jobs || ! hybrid_probe "$NEXT" "$CANDIDATE" || ! hybrid_public "$NEXT"; then
    hybrid_return || fail recovery
    return 1
  fi
  RETURNABLE=yes; hybrid_commit "$OTHER" || return 1
  hybrid_audit promoted
}

hybrid_candidate_ready(){
  if [[ $1 != "$2" ]]; then hybrid_attest "$NEXT"; return; fi
  # CI-only revisions may have identical runtime bytes. Publishing again would
  # first invalidate the serving slot's marker. Verify it without writing.
  [[ $COMPATIBILITY == automatic ]] || return 1
  dc run --rm --no-deps -T --entrypoint php "${NEXT}php" -r '
    require "app/autoload.php";
    use FMonitor2\Runtime\{RuntimeConfiguration, RuntimeStorage, RuntimeStartupAttestation, MariaDbRuntimeReadiness};
    $config = RuntimeConfiguration::fromEnvironment(getenv());
    if ($config->value("FMONITOR_READINESS_SCOPE") !== "build") exit(1);
    RuntimeStorage::assertReady($config);
    RuntimeStartupAttestation::assertApplicable($config, MariaDbRuntimeReadiness::assertDeepReady($config));'
}

hybrid_switch(){
  local hash
  hybrid_snapshot
  hash=$(sha256sum "$ENV_FILE" | awk '{print $1}')
  cp "$ENV_FILE" "$HD/$OTHER.env"
  awk -v ref="$FMONITOR_RUNTIME_IMAGE" -v id="$IMAGE_ID" -v rev="$FMONITOR_SOURCE_REVISION" -v hash="$hash" '
    /^image=/{print "image=" ref;next} /^image_id=/{print "image_id=" id;next}
    /^source=/{print "source=" rev;next} /^config_hash=/{print "config_hash=" hash;next} {print}
  ' "$HD/installed" >"$HD/$OTHER.receipt"
  chmod 600 "$HD/$OTHER.env" "$HD/$OTHER.receipt"
  if [[ $OTHER == green ]]; then GREEN_IMAGE=$IMAGE_ID; else BLUE_IMAGE=$IMAGE_ID; fi
  hybrid_select; RETURNABLE=no; hybrid_save preparing
  local build_file=/usr/local/share/fmonitor2/runtime-build-id running_build candidate_build
  running_build=$(dc exec -T "${PREFIX}php" head -n 1 "$build_file") || fail build
  candidate_build=$(docker run --rm --network none --entrypoint head "$CANDIDATE" -n 1 "$build_file") || fail build
  if [[ ! $running_build =~ ^[0-9a-f]{64}$ || ! $candidate_build =~ ^[0-9a-f]{64}$ ]] ||
     ! hybrid_candidate_ready "$running_build" "$candidate_build" || ! dc up -d --wait "${NEXT}php" "${NEXT}web" || ! hybrid_probe "$NEXT" "$CANDIDATE"; then
    hybrid_audit candidate-failed; hybrid_save stable; return 1
  fi
  if ! nightly_still_fresh; then
    hybrid_audit expired-during-preparation; hybrid_save stable; return 1
  fi
  hybrid_promote
}

hybrid_rollback(){
  lock; prereq; installed; installed_image
  [[ $HYBRID == true && $RETURNABLE == yes ]] || fail rollback
  [[ ${EXPECTED_SOURCE:-} == "$FMONITOR_SOURCE_REVISION" && ${EXPECTED_GENERATION:-} == "$GEN" ]] || fail stale
  hybrid_check_active
  hybrid_compatible "$LIVE" "$CANDIDATE" reverse || fail compatibility
  hybrid_probe "$NEXT" "$CANDIDATE" || fail rollback-readiness
  hybrid_snapshot; hybrid_save preparing; hybrid_promote
}

hybrid_resume(){
  installed any; verify_receipt_images
  grep -qx "config_hash=$(sha256sum "$ENV_FILE" | awk '{print $1}')" "$HD/installed" || fail config-drift
  case $PHASE in
    enabling) hybrid_legacy;;
    preparing) hybrid_check_active; hybrid_use "$ACTIVE" "$LIVE"; hybrid_jobs; hybrid_save stable;;
    returning|switching)
      if ! hybrid_public "$PREFIX" && ! hybrid_public "$NEXT"; then fail unknown-route; fi
      hybrid_return;;
    *) fail phase;;
  esac
}
