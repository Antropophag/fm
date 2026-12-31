#!/usr/bin/env bash
# Sourced only for the explicit offline operator action, after validated config.
inspection_history_cmd(){
  lock; prereq; installed; installed_image
  inspection_history_locked
}

# Internal window steps run under the same project lock as backup and restart.
inspection_history_locked(){
  local dir="$FMONITOR_DEPLOY_STATE_DIR/inspection-history" running actor
  [[ $FMONITOR_MIGRATION_DB_USER == root && ${FMONITOR_OTIZ_DISPLAY_ENABLED:-false} == true ]] || fail history
  [[ $HISTORY_TICKET =~ ^[a-zA-Z0-9._#:-]{1,100}$ && $HISTORY_TICKET != -* ]] || fail history-ticket
  [[ -d $dir && ! -L $dir && $(realpath "$dir") == "$dir" ]] || fail history-directory
  actor=$(id -un) || fail history-actor
  if [[ $VERB == enable-inspection-history ]]; then actor="${actor}.job-${CI_JOB_ID:-local}"; fi
  [[ $actor =~ ^[a-zA-Z0-9._-]{1,80}$ ]] || fail history-actor
  running=$(recovery_running_writers) || fail history-writers
  [[ -z $running ]] || fail history-writers
  hybrid_no_oneoffs || fail history-writers
  if [[ $HYBRID == true ]]; then
    # Emergency revocation must still work when nginx is unavailable.
    case $HISTORY_ACTION in
      recover|suspend|restore|rollback) hybrid_quiet || fail history-writers;;
      *) hybrid_history_stopped;;
    esac
  fi
  case $HISTORY_ACTION in
    initialize|expand|install|check-direct|convert)
      [[ ${FMONITOR_INSPECTION_WRITE_MODE-direct} == direct ]] || fail history-phase;;
    rollback) :;;
    *) [[ ${FMONITOR_INSPECTION_WRITE_MODE-direct} == atomic ]] || fail history-phase;;
  esac
  # An older slot may reject the expanded schema. Invalidate rollback and
  # nightly evidence before the first DDL, even if the operation is interrupted.
  if [[ $HYBRID == true && ( $HISTORY_ACTION == expand || $HISTORY_ACTION == rollback ) ]]; then
    rm -f "$HD/nightly"
    if [[ $RETURNABLE == yes ]]; then
      RETURNABLE=no; GEN=$((GEN+1)); hybrid_save stable
    fi
  fi
  # The locked runtime cannot prepare a new generation. Use a short-lived
  # deployment process against the same DSN, never pass admin secrets to jobs.
  local -a common=(--profile deployment run --rm --no-deps -T --entrypoint php
    -e FMONITOR_OTIZ_DISPLAY_KEY -e "FMONITOR_OTIZ_HISTORY_SOURCE=$COMPOSE_PROJECT_NAME"
    -e FMONITOR_OTIZ_DISPLAY_DIR=/home/fmonitor/.local/state/otiz-display
    -e FMONITOR_OTIZ_HISTORY_DIR=/home/fmonitor/.local/state/otiz-history-v3)
  if [[ $HISTORY_ACTION == publish ]]; then
    # The host operator need not traverse the private UID 10001 directory.
    # The overlay refuses a missing bind source; PHP checks the inode inside it.
    dc "${common[@]}" \
      -e FMONITOR_INSPECTION_WRITE_MODE=atomic -e FMONITOR_OTIZ_HISTORY_CONTROL=/run/fmonitor-history \
      migrate bin/yii otiz-display/prepare --interactive=0
    return
  fi
  local -a args=(bin/yii inspection-history/manage "$HISTORY_ACTION" "$HISTORY_TICKET")
  if [[ -n $HISTORY_ARGUMENT ]]; then args+=("$HISTORY_ARGUMENT"); fi
  if [[ $HISTORY_ACTION == initialize ]]; then
    dc --profile deployment run --rm --no-deps -T --entrypoint sh migrate -ec \
      'umask 077; mkdir /home/fmonitor/.local/state/otiz-history-v3' || fail history-index
  fi
  dc "${common[@]}" -v "$dir:/run/fmonitor-history-admin" \
    -e "FMONITOR_INSPECTION_WRITE_MODE=${FMONITOR_INSPECTION_WRITE_MODE-direct}" \
    -e FMONITOR_INSPECTION_AUTHORITY=/run/fmonitor-history-admin/authority \
    -e "FMONITOR_INSPECTION_OPERATOR=$actor" -e "FMONITOR_INSPECTION_RUNTIME_USER=$FMONITOR_DB_USER" \
    -e FMONITOR_INSPECTION_RUNTIME_PASSWORD_FILE=/run/fmonitor-secrets/database-password \
    -e FMONITOR_INSPECTION_IMPORT_USER=fm2_history_import \
    -e FMONITOR_INSPECTION_IMPORT_PASSWORD_FILE=/run/fmonitor-history-admin/import-password \
    -e FMONITOR_INSPECTION_REPAIR_PASSWORD_FILE=/run/fmonitor-history-admin/repair-password \
    -e FMONITOR_INSPECTION_OWNER=fm2_history_owner -e FMONITOR_INSPECTION_REPAIR_USER=fm2_history_repair \
    migrate "${args[@]}" --interactive=0
}
