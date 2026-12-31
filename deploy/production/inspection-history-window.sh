#!/usr/bin/env bash
# Fixed one-shot transition. There is deliberately no CI interface to repair,
# arbitrary SQL, account names, passwords, generations or an alternate target.
history_window_step(){
  local HISTORY_ACTION=$1 HISTORY_ARGUMENT=${2:-} HISTORY_TICKET="378-${CI_JOB_ID:-local}"
  inspection_history_locked
}

history_window_secrets(){
  local dir="$HD/inspection-history"
  [[ ! -e $dir && ! -L $dir && $(realpath "$HD") == "$HD" ]] || fail history-directory
  mkdir -m 700 "$dir"
  fresh_dir=true
  docker run --rm --network none --user 0:0 --entrypoint sh \
    --mount "type=bind,source=$dir,target=/control" "$IMAGE_ID" -ec '
      umask 077; set -C
      for file in import-password repair-password; do
        php -r "echo bin2hex(random_bytes(32));" > "/control/$file"
        test "$(wc -c < "/control/$file")" -eq 64
      done
      chown 10001:10001 /control/import-password /control/repair-password /control
    '
}

history_window_candidate(){
  local installed_env="$HD/installed.env"
  regular_private "$installed_env" && cmp -s "$ENV_FILE" "$installed_env" || fail installation
  # Only the live .env is allowed under the checkout. Validate outside it.
  candidate=$(mktemp "$HD/history-candidate.XXXXXXXX")
  awk '!/^FMONITOR_INSPECTION_WRITE_MODE=/' "$installed_env" > "$candidate"
  printf 'FMONITOR_INSPECTION_WRITE_MODE=atomic\n' >> "$candidate"
  bash "$ROOT/deploy/production/manage" check-config --env-file "$candidate"
  [[ $(hybrid_history_change "$installed_env" "$candidate") == switch ]] || fail history-config
  staging=$(mktemp "$ENV_FILE.history.XXXXXXXX")
  cp "$candidate" "$staging"
  candidate_sum=$(sha256sum "$staging")
}

history_window_activate(){
  local generation count
  generation=$(history_window_step prepare) || return 1
  [[ $generation =~ ^[0-9a-f]{32}$ ]] || return 1
  count=$(history_window_step publish) || return 1
  [[ $count =~ ^[0-9]+$ ]] || return 1
  note "HISTORY_WINDOW published=$count"
  # The corporate register is populated. A zero result is not proof of readiness there.
  [[ $COMPOSE_PROJECT_NAME != fm2-prod-fm || $count != 0 ]] || return 1
  history_window_step activate "$generation"
}

# Only the pre-DDL path can restart the old profile or remove unused secrets.
history_window_cleanup(){
  local rc=$? dir="$HD/inspection-history"
  set +e
  if [[ -n $candidate ]]; then rm -f -- "$candidate"; fi
  if [[ -n $staging ]]; then rm -f -- "$staging"; fi
  if [[ $restart == true ]]; then
    (installed && installed_image && start_services) || note 'HISTORY_WINDOW direct restart failed' >&2
  fi
  if [[ $fresh_dir == true && -d $dir && ! -L $dir ]]; then
    docker run --rm --network none --user 0:0 --entrypoint sh \
      --mount "type=bind,source=$dir,target=/control" "$IMAGE_ID" -ec '
        test ! -e /control/authority
        rm -f /control/import-password /control/repair-password
      ' && rmdir "$dir" || note 'HISTORY_WINDOW unused secret directory retained' >&2
  fi
  exit "$rc"
}

enable_inspection_history(){
  set +x
  [[ ${EXPECTED_SOURCE:-} =~ ^[0-9a-f]{40}$ && $EXPECTED_SOURCE == "$FMONITOR_SOURCE_REVISION" ]] || fail revision
  [[ $PWD == "$ROOT" && $ENV_FILE == .env && -O $ENV_FILE && -z $ARG_PATH ]] || fail ENV_FILE
  [[ $FMONITOR_JOBS_ENABLED == true && ${FMONITOR_OTIZ_DISPLAY_ENABLED:-false} == true &&
     ${FMONITOR_INSPECTION_WRITE_MODE-direct} == direct && $FMONITOR_MIGRATION_DB_USER == root ]] || fail history-phase
  lock; prereq; installed; installed_image
  [[ $HYBRID == true && $PHASE == stable ]] || fail history-hybrid
  hybrid_check_active; hybrid_preflight "${PREFIX}php"; jobs_healthy || fail history-health
  hybrid_no_oneoffs || fail history-writers
  image verify
  [[ $IMAGE_ID == "$LIVE" ]] || fail history-release
  local backup_path="$FMONITOR_BACKUP_ROOT/update-$EXPECTED_SOURCE-$(date -u +%Y%m%dT%H%M%SZ)-$$"
  local candidate='' staging='' candidate_sum='' activated=false restart=false fresh_dir=false
  # Exit traps in this subshell cannot replace the outer project lock's cleanup.
  (
    trap history_window_cleanup EXIT
    history_window_candidate
    history_window_secrets
    restart=true
    note 'HISTORY_WINDOW stopping writers for verified backup'
    verified_update_backup "$backup_path" "$EXPECTED_SOURCE" "$IMAGE_ID" "$FMONITOR_RUNTIME_IMAGE"
    recovery_verify_runtime "$backup_path/runtime" "$EXPECTED_SOURCE" "$FMONITOR_RUNTIME_IMAGE" "$IMAGE_ID"
    note 'HISTORY_WINDOW backup verified'
    # No DDL or privilege changes yet. A rejected preflight can resume #375.
    history_window_step check-direct
    history_window_step initialize
    restart=false; fresh_dir=false
    history_window_step expand
    hybrid_history_stopped
    regular_private "$ENV_FILE" && cmp -s "$ENV_FILE" "$HD/installed.env" &&
      [[ $(sha256sum "$staging") == "$candidate_sum" ]] || fail history-config
    note 'HISTORY_WINDOW converting verified direct profile'
    history_window_step convert
    # Never restore a direct .env automatically after narrowing grants.
    mv -f -- "$staging" "$ENV_FILE"; staging=''
    export FMONITOR_INSPECTION_WRITE_MODE=atomic
    hybrid_maintenance
    receipt failed
    provision
    # The installed profile works without the index. Record it before locking
    # accounts so the normal offline recover/resume path survives interruption.
    receipt installed
    if (history_window_activate); then
      activated=true
    else
      note 'HISTORY_WINDOW activation refused; resuming restricted full calculation' >&2
      history_window_step recover
      history_window_step resume
    fi
    start_services
    health; jobs_healthy
    qualify_integrations || fail history-integrations
    rotate_after_success "$backup_path" || fail BACKUP
    [[ $activated == true ]] || fail history-activation
    note 'HISTORY_WINDOW active'
  )
}
