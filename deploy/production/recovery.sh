#!/usr/bin/env bash
# Sourced by deploy/production/manage after configuration validation and export.

recovery_running_writers(){
  local service inventory
  inventory=$(dc ps --all --status running --status restarting --status paused --services) || return 1
  for service in jobs-scheduler jobs-worker jobs-mail web green-web php green-php; do
    if grep -qx "$service" <<<"$inventory"; then printf '%s\n' "$service" || return 1; fi
  done
}

recovery_stop_writers(){
  local running_name=$1 service inventory final_inventory
  eval "$running_name=()"
  drain_jobs || return 1
  inventory=$(recovery_running_writers) || return 1
  for service in jobs-scheduler jobs-worker jobs-mail web green-web php green-php; do
    if grep -qx "$service" <<<"$inventory"; then
      eval "$running_name+=(\"$service\")"
      dc stop "$service" || return 1
    fi
  done
  final_inventory=$(dc ps --all --status running --status restarting --status paused --services) || return 1
  while IFS= read -r service; do
    case $service in db|router|'') continue;; esac
    note 'Writer still running after stop.' >&2; return 1
  done <<<"$final_inventory"
  if [[ ${HYBRID:-false} == true ]]; then hybrid_quiet || return 1; fi
}

recovery_resume_writers(){
  if [[ ${HYBRID:-false} == true ]]; then hybrid_resume_services "$@"; return; fi
  (($# == 0)) || dc up -d --wait "$@"
}

recovery_private_manifest(){
  local runtime=$1 config=$2 output=$3 config_sha runtime_sha
  config_sha=$(sha256sum "$config" | awk '{print $1}') || return 1
  runtime_sha=$(sha256sum "$runtime/manifest.json" | awk '{print $1}') || return 1
  printf '{"formatVersion":"fmonitor-production-private-v1","sourceProject":"%s","configSha256":"%s","runtimeManifestSha256":"%s"}\n' \
    "$COMPOSE_PROJECT_NAME" "$config_sha" "$runtime_sha" >"$output" || return 1
  chmod 600 "$output" || return 1
}

recovery_host_ownership(){
  local path=$1 image_ref=$2
  docker run --rm --network none --user 0:0 --entrypoint chown \
    --mount "type=bind,source=$path,target=/private-output" "$image_ref" -R "$(id -u):$(id -g)" /private-output
}

backup_core(){
  local destination=$1 keep_stopped=${2:-false}
  local backup_image=${3:-$IMAGE_ID} backup_source=${4:-$FMONITOR_SOURCE_REVISION} backup_image_id=${5:-$IMAGE_ID} backup_image_reference=${6:-$FMONITOR_RUNTIME_IMAGE}
  local config_source stage canonical config service resumed=false expected_config_hash actual_config_hash
  config_source=$(installed_env_path) || return 1
  local running=()
  ensure_private_backup_root
  local destination_parent; destination_parent=$(realpath "$(dirname "$destination")") || fail BACKUP
  [[ $destination == /* && $destination_parent == "$(realpath "$FMONITOR_BACKUP_ROOT")" && ! -e $destination && ! -L $destination ]] || fail BACKUP
  [[ -f $config_source && ! -L $config_source ]] || fail installation
  expected_config_hash=$(sed -n 's/^config_hash=//p' "${FMONITOR_DEPLOY_STATE_DIR}/installed")
  actual_config_hash=$(sha256sum "$config_source" | awk '{print $1}')
  [[ $expected_config_hash =~ ^[0-9a-f]{64}$ && $actual_config_hash == "$expected_config_hash" ]] || fail installation
  if ! recovery_stop_writers running; then
    if (( ${#running[@]} )); then
      note 'Backup failed while quiescing; writers remain stopped or partially stopped.' >&2
    else
      note 'Backup cancelled before stopping writers.' >&2
    fi
    return 1
  fi
  stage="$destination.stage.$$.$RANDOM"
  if ! (umask 077; set -o noclobber; mkdir -m 700 "$stage"); then
    if [[ $keep_stopped == false && ${#running[@]} -gt 0 ]]; then recovery_resume_writers "${running[@]}" || true; fi
    fail BACKUP
  fi
  canonical="$stage/runtime"; config="$stage/restore.env"
  if ! cp "$config_source" "$config" || ! chmod 600 "$config"; then
    rm -rf "$stage"
    if [[ $keep_stopped == false && ${#running[@]} -gt 0 ]]; then recovery_resume_writers "${running[@]}" || true; fi
    return 1
  fi
  local resolved="$stage/restore.env.resolved" receipt_file="${FMONITOR_DEPLOY_STATE_DIR}/installed"
  local app_platform database_image database_image_id database_platform installed_mode= line value recovery_mode
  while IFS= read -r line || [[ -n $line ]]; do
    [[ $line == FMONITOR_IMAGE_MODE=* ]] || continue
    value=${line#*=}
    if [[ $value == \"*\" && ${value: -1} == \" ]] || [[ $value == \'*\' && ${value: -1} == \' ]]; then value=${value:1:${#value}-2}; fi
    installed_mode=$value
  done <"$config_source"
  [[ $installed_mode =~ ^(build|pull|local)$ ]] || fail FMONITOR_IMAGE_MODE
  recovery_mode=$installed_mode; [[ $recovery_mode != build ]] || recovery_mode=local
  app_platform=$(sed -n 's/^application_platform=//p' "$receipt_file")
  database_image=$(sed -n 's/^database_image=//p' "$receipt_file")
  database_image_id=$(sed -n 's/^database_image_id=//p' "$receipt_file")
  database_platform=$(sed -n 's/^database_platform=//p' "$receipt_file")
  if ! awk -v mode="$recovery_mode" -v source="$backup_source" -v image="$backup_image_reference" -v image_id="$backup_image_id" \
      -v app_platform="$app_platform" -v database_image="$database_image" \
      -v database_image_id="$database_image_id" -v database_platform="$database_platform" '
    BEGIN {
      values["FMONITOR_IMAGE_MODE"]=mode; values["FMONITOR_SOURCE_REVISION"]=source
      values["FMONITOR_RUNTIME_IMAGE"]=image; values["FMONITOR_APPLICATION_IMAGE_ID"]=image_id
      values["FMONITOR_APPLICATION_PLATFORM"]=app_platform; values["FMONITOR_DATABASE_IMAGE"]=database_image
      values["FMONITOR_DATABASE_IMAGE_ID"]=database_image_id; values["FMONITOR_DATABASE_PLATFORM"]=database_platform
    }
    /^[A-Z][A-Z0-9_]*=/ { key=$0; sub(/=.*/,"",key); if (key in values) { print key "=" values[key]; seen[key]=1; next } }
    { print }
    END { for (key in values) if (!(key in seen)) print key "=" values[key] }
  ' "$config" >"$resolved" || ! chmod 600 "$resolved" || ! mv "$resolved" "$config"; then
    rm -rf "$stage"
    if [[ $keep_stopped == false && ${#running[@]} -gt 0 ]] && recovery_resume_writers "${running[@]}"; then resumed=true; fi
    note "Backup recovery configuration failed; writers $([[ $resumed == true ]] && printf resumed || printf stopped)." >&2
    return 1
  fi
  if ! docker run --rm --network none --user 0:0 --entrypoint chown \
      --mount "type=bind,source=$stage,target=/backup" "$backup_image" 10001:10001 /backup; then
    recovery_host_ownership "$stage" "$backup_image" || true; rm -rf "$stage"
    if [[ $keep_stopped == false && ${#running[@]} -gt 0 ]]; then recovery_resume_writers "${running[@]}" || true; fi
    return 1
  fi
  if ! ( export FMONITOR_DB_HOST=db FMONITOR_DB_PORT=3306; \
    docker run --rm --network "${COMPOSE_PROJECT_NAME}_default" --user 10001:10001 \
      -e FMONITOR_DB_HOST -e FMONITOR_DB_PORT -e FMONITOR_DB_NAME -e FMONITOR_DB_USER \
      -e FMONITOR_DB_PASSWORD -e FMONITOR_PROCESS_TABLE_PREFIX -e FMONITOR_LEGACY_TABLE_PREFIX \
      -e FMONITOR_SESSION_INSTANCE -e FMONITOR_YII_COOKIE_VALIDATION_KEY -e FMONITOR_YII_IDENTITY_KEY \
      -e FMONITOR_TRUSTED_REQUEST_HOST -e FMONITOR_TRUSTED_REQUEST_SCHEME \
      -e FMONITOR_SESSION_STATE_ROOT=/home/fmonitor/.local/state/fmonitor2 \
      -e FMONITOR_YII_SESSION_PATH=/home/fmonitor/.local/state/fmonitor2/yii-sessions \
      -e FMONITOR_ARTIFACT_STORAGE_ROOT=/home/fmonitor/.local/state/fmonitor2/artifacts \
      -e FMONITOR_ORIGINAL_DB_PASSWORD_FILE=/run/fmonitor-secrets/database-password \
      -e FMONITOR_ORIGINAL_SAFE_LOG_FILE=/home/fmonitor/.local/state/fmonitor2/log/original-safe.jsonl \
      --mount "type=volume,source=${COMPOSE_PROJECT_NAME}_state,target=/home/fmonitor/.local/state" \
      --mount "type=volume,source=${COMPOSE_PROJECT_NAME}_secrets,target=/run/fmonitor-secrets" \
      --mount "type=bind,source=$ROOT/deploy/production/mariadb-client.cnf,target=/etc/mysql/mariadb.conf.d/99-fmonitor-packet.cnf,readonly" \
      --mount "type=bind,source=$stage,target=/backup" "$backup_image" \
      php bin/fmonitor2-runtime-recovery.php backup --destination /backup/runtime \
      --source-commit "$backup_source" --image-reference "$backup_image_reference" --image-id "$backup_image_id" --writers-stopped ); then
    recovery_host_ownership "$stage" "$backup_image" || true; rm -rf "$stage"
    if [[ $keep_stopped == false && ${#running[@]} -gt 0 ]] && recovery_resume_writers "${running[@]}"; then resumed=true; fi
    note "Backup failed; writers $([[ $resumed == true ]] && printf resumed || printf stopped)." >&2
    return 1
  fi
  if ! recovery_host_ownership "$stage" "$backup_image" \
      || ! recovery_private_manifest "$canonical" "$config" "$stage/private-manifest.json" \
      || ! find "$stage" -type d -exec chmod 700 {} + \
      || ! find "$stage" -type f -exec chmod 600 {} + \
      || ! mv -n "$stage" "$destination" || [[ -e $stage ]]; then
    rm -rf "$stage"
    if [[ $keep_stopped == false && ${#running[@]} -gt 0 ]] && recovery_resume_writers "${running[@]}"; then resumed=true; fi
    note "Backup publication failed; writers $([[ $resumed == true ]] && printf resumed || printf stopped)." >&2
    return 1
  fi
  if [[ $keep_stopped == false && ${#running[@]} -gt 0 ]] && ! recovery_resume_writers "${running[@]}"; then
    note 'Backup created, but prior writers could not be resumed.' >&2
    return 1
  fi
  note "Backup created: $destination"
}

do_backup(){
  lock; prereq; installed; installed_image
  local receipt_file="${FMONITOR_DEPLOY_STATE_DIR}/installed" source image
  IMAGE_ID=$(sed -n 's/^image_id=//p' "$receipt_file")
  source=$(sed -n 's/^source=//p' "$receipt_file"); image=$(sed -n 's/^image=//p' "$receipt_file")
  local destination=${ARG_PATH:-"${FMONITOR_BACKUP_ROOT}/backup-$(date -u +%Y%m%dT%H%M%SZ)-$$"}
  backup_core "$destination" false "$IMAGE_ID" "$source" "$IMAGE_ID" "$image"
}

update_cmd(){
  lock; prereq; installed any
  update_locked
}

# The caller holds the project lock and has checked the installation receipt.
update_locked(){
  local receipt_file="${FMONITOR_DEPLOY_STATE_DIR}/installed" old_source old_image old_image_id old_config_hash current_config_hash
  old_source=$(sed -n 's/^source=//p' "$receipt_file"); old_image=$(sed -n 's/^image=//p' "$receipt_file"); old_image_id=$(sed -n 's/^image_id=//p' "$receipt_file")
  old_config_hash=$(sed -n 's/^config_hash=//p' "$receipt_file"); current_config_hash=$(sha256sum "$ENV_FILE" | awk '{print $1}')
  [[ $old_source != "$FMONITOR_SOURCE_REVISION" || $old_image != "$FMONITOR_RUNTIME_IMAGE" || $old_config_hash != "$current_config_hash" ]] || { installed_image; start_services; return; }
  installed_database_image
  local history_change=ordinary
  if [[ ${HYBRID:-false} == true ]]; then
    regular_private "$HD/installed.env" || fail installation
    [[ $(sha256sum "$HD/installed.env" | awk '{print $1}') == "$old_config_hash" ]] || fail installation
    history_change=$(hybrid_history_change "$HD/installed.env" "$ENV_FILE") || fail history-config
    if [[ $history_change == switch ]]; then
      [[ $old_source == "$FMONITOR_SOURCE_REVISION" && $old_image == "$FMONITOR_RUNTIME_IMAGE" ]] || fail history-release
      installed_image
      hybrid_history_stopped
      hybrid_preflight router
    else
      hybrid_check_active; hybrid_preflight "${PREFIX}php"
    fi
  fi
  if [[ $old_source == "$FMONITOR_SOURCE_REVISION" && $old_image == "$FMONITOR_RUNTIME_IMAGE" ]]; then image verify; else image; fi
  local new_image_id=$IMAGE_ID backup_path="${FMONITOR_BACKUP_ROOT}/update-$old_source-$(date -u +%Y%m%dT%H%M%SZ)-$$"
  local stored_old_source
  stored_old_source=$(docker image inspect "$old_image_id" --format '{{index .Config.Labels "org.opencontainers.image.revision"}}') || fail update
  [[ $stored_old_source == "$old_source" ]] || fail update
  if [[ ${HYBRID:-false} == true ]]; then
    hybrid_choose "$old_image_id" "$new_image_id" "$old_config_hash" "$current_config_hash"
    if [[ $history_change == switch ]]; then
      [[ $MODE == maintenance && $old_image_id == "$new_image_id" ]] || fail history-release
      hybrid_history_stopped
    elif [[ $MODE == fast ]]; then hybrid_switch; return; fi
  fi
  verified_update_backup "$backup_path" "$old_source" "$old_image_id" "$old_image" || return 1
  finish_verified_update "$backup_path" "$history_change" "$new_image_id"
}

# Also used by the one-shot history window, before any DDL or grant change.
verified_update_backup(){
  local backup_path=$1 old_source=$2 old_image_id=$3 old_image=$4
  if ! backup_core "$backup_path" true "$old_image_id" "$old_source" "$old_image_id" "$old_image"; then return 1; fi
  [[ $(docker image inspect "$old_image_id" --format '{{index .Config.Labels "org.opencontainers.image.revision"}}') == "$old_source" ]] || { note 'Old installed image identity changed during backup.' >&2; return 1; }
  if ! recovery_verify_bundle "$backup_path/runtime" "$backup_path/restore.env" "$old_source" \
      "$old_image" "$old_image_id" "$COMPOSE_PROJECT_NAME" "$old_image_id"; then
    note 'Backup verification failed before migration; writers stopped.' >&2
    return 1
  fi
}

finish_verified_update(){
  local backup_path=$1 history_change=$2 new_image_id=$3
  # A migration may make even a recent snapshot unsuitable for the next pair.
  if [[ ${HYBRID:-false} == true ]]; then rm -f "$HD/nightly"; fi
  IMAGE_ID=$new_image_id
  if [[ $history_change == switch ]]; then
    # Same image on the same slot: until the checkpoint the old receipt is
    # still valid. After it even SIGKILL must leave a resumable candidate.
    hybrid_maintenance
    receipt failed
  else
    receipt updating
    if [[ ${HYBRID:-false} == true ]]; then hybrid_maintenance; fi
  fi
  if ! provision verified-update || ! start_services || ! receipt installed; then
    stop_all_writers || true
    receipt failed || note 'Failed update receipt remains unresolved.' >&2
    note "Update failed; writers stopped. Recovery backup: $backup_path" >&2
    return 1
  fi
  note 'UPDATE_INSTALL OK'
  # External source outages must not leave an otherwise healthy update stopped.
  qualify_integrations || note 'Integration verification failed; updated application remains running.' >&2
  if ! rotate_after_success "$backup_path"; then
    note 'BACKUP_ROTATION FAILED' >&2
    note 'Update installed; backup rotation failed. Checking public readiness.' >&2
    public_check_locked
    return 1
  fi
  note 'BACKUP_ROTATION OK'
}

resume_update_cmd(){
  lock; prereq
  local f="${FMONITOR_DEPLOY_STATE_DIR}/installed" expected actual
  [[ -f $f && ! -L $f ]] || fail installation
  if [[ ${HYBRID:-false} == true && $PHASE != stable ]]; then hybrid_resume; return; fi
  if grep -qx 'state=installed' "$f"; then installed; installed_image; return; fi
  grep -qx 'state=failed' "$f" || fail update
  ensure_unowned_or_owned || return 1
  expected=$(sed -n 's/^config_hash=//p' "$f"); actual=$(sha256sum "$ENV_FILE" | awk '{print $1}')
  [[ $expected == "$actual" ]] || fail update
  grep -qx "source=${FMONITOR_SOURCE_REVISION}" "$f" || fail update
  grep -qx "image=${FMONITOR_RUNTIME_IMAGE}" "$f" || fail update
  image verify || return 1
  installed_image || return 1
  # A failed receipt is written only after update's successful backup. Resume
  # that exact immutable candidate; never promote an arbitrary current checkout.
  stop_all_writers || return 1
  if ! provision verified-update || ! start_services || ! receipt installed; then
    stop_all_writers || true
    note 'Interrupted update could not be resumed; failed receipt retained.' >&2
    return 1
  fi
  note 'Interrupted update resumed; external integrations retry through scheduled jobs.'
}

recovery_verify_bundle(){
  local canonical=$1 config=$2 source=$3 image_ref=$4 image_id=$5 source_project=$6 target_file
  target_file=$(realpath "$ENV_FILE") || return 1
  docker run --rm --network none --user 0:0 \
    --mount "type=bind,source=$canonical,target=/bundle,readonly" \
    --mount "type=bind,source=$(dirname "$config"),target=/private,readonly" \
    --mount "type=bind,source=$target_file,target=/target.env,readonly" \
    "${7:-$image_ref}" php deploy/production/recovery-manifest.php verify /bundle "$source" "$image_ref" "$image_id" /private/restore.env /target.env "$source_project"
}

restore_cmd(){
  [[ -n $ARG_PATH && $ARG_PATH == /* && -d $ARG_PATH && ! -L $ARG_PATH ]] || fail BACKUP
  local canonical="$ARG_PATH/runtime" config="$ARG_PATH/restore.env" private="$ARG_PATH/private-manifest.json"
  [[ -d $canonical && -f $config && ! -L $config && -f $private && ! -L $private ]] || fail BACKUP
  local source source_image source_image_id source_project
  source=$(sed -n 's/.*"sourceCommit":"\([0-9a-f]*\)".*/\1/p' "$canonical/manifest.json")
  source_image=$(sed -n 's/.*"imageReference":"\([^"]*\)".*/\1/p' "$canonical/manifest.json")
  source_image_id=$(sed -n 's/.*"imageId":"\([^"]*\)".*/\1/p' "$canonical/manifest.json")
  source_project=$(sed -n 's/.*"sourceProject":"\([^"]*\)".*/\1/p' "$private")
  [[ $source == "$FMONITOR_SOURCE_REVISION" && $source_image == "$FMONITOR_RUNTIME_IMAGE" && $source_project != "$COMPOSE_PROJECT_NAME" ]] || fail BACKUP
  lock; prereq; image; [[ $IMAGE_ID == "$source_image_id" ]] || fail BACKUP
  ensure_unowned_or_owned; [[ ! -e "${FMONITOR_DEPLOY_STATE_DIR}/installed" ]] || fail installation
  ! docker network inspect "${COMPOSE_PROJECT_NAME}_default" >/dev/null 2>&1 || fail installation
  recovery_verify_bundle "$canonical" "$config" "$source" "$source_image" "$source_image_id" "$source_project" || fail BACKUP
  recovery_verify_runtime "$canonical" "$source" "$source_image" "$source_image_id" || fail BACKUP
  restore_verified_target "$canonical" "$source" "$source_image" "$source_image_id"
}

recovery_verify_runtime(){
  local canonical=$1 source=$2 source_image=$3 source_image_id=$4
  if ! ( export FMONITOR_DB_HOST=db FMONITOR_DB_PORT=3306; docker run --rm --network none --user 0:0 --entrypoint sh \
      -e FMONITOR_DB_HOST -e FMONITOR_DB_PORT -e FMONITOR_DB_NAME -e FMONITOR_DB_USER -e FMONITOR_DB_PASSWORD \
      -e FMONITOR_PROCESS_TABLE_PREFIX -e FMONITOR_LEGACY_TABLE_PREFIX -e FMONITOR_SESSION_INSTANCE \
      -e FMONITOR_YII_COOKIE_VALIDATION_KEY -e FMONITOR_YII_IDENTITY_KEY -e FMONITOR_TRUSTED_REQUEST_HOST -e FMONITOR_TRUSTED_REQUEST_SCHEME \
      -e FMONITOR_SESSION_STATE_ROOT=/home/fmonitor/.local/state/fmonitor2 \
      -e FMONITOR_YII_SESSION_PATH=/home/fmonitor/.local/state/fmonitor2/yii-sessions \
      -e FMONITOR_ARTIFACT_STORAGE_ROOT=/home/fmonitor/.local/state/fmonitor2/artifacts \
      -e FMONITOR_ORIGINAL_DB_PASSWORD_FILE=/private/database-password \
      -e FMONITOR_ORIGINAL_SAFE_LOG_FILE=/home/fmonitor/.local/state/fmonitor2/log/original-safe.jsonl \
      --mount "type=bind,source=$canonical,target=/source-bundle,readonly" \
      "$source_image_id" -c 'set -eu; install -d -m 0700 -o 10001 -g 10001 /trusted/bundle; cp -p /source-bundle/database.sql /source-bundle/manifest.json /source-bundle/state.tar /trusted/bundle/; chown 10001:10001 /trusted/bundle/*; exec setpriv --reuid=10001 --regid=10001 --clear-groups php bin/fmonitor2-runtime-recovery.php "$@"' -- \
      verify --bundle /trusted/bundle --source-commit "$source" --image-reference "$source_image" --image-id "$source_image_id" ); then
    return 1
  fi
}

restore_verified_target(){
  local canonical=$1 source=$2 source_image=$3 source_image_id=$4
  local password_dir="${FMONITOR_DEPLOY_STATE_DIR}/restore-private.$$.$RANDOM"
  local password_file="$password_dir/database-password"
  dc up -d --wait db
  dc --profile deployment run --rm -e FMONITOR_MIGRATION_DB_USER -e FMONITOR_MIGRATION_DB_PASSWORD --entrypoint php prepare bin/yii local-runtime/provision-database --interactive=0
  docker run --rm --network none --user 0:0 --entrypoint sh \
    --mount "type=volume,source=${COMPOSE_PROJECT_NAME}_state,target=/home/fmonitor/.local/state,volume-nocopy" \
    "$FMONITOR_RUNTIME_IMAGE" -c 'test ! -e /home/fmonitor/.local/state/fmonitor2 && chown 10001:10001 /home/fmonitor/.local/state && chmod 0700 /home/fmonitor/.local/state'
  (umask 077; mkdir -m 700 "$password_dir"; printf '%s' "$FMONITOR_MIGRATION_DB_PASSWORD" >"$password_file"; chmod 600 "$password_file")
  if ! ( export FMONITOR_DB_HOST=db FMONITOR_DB_PORT=3306 FMONITOR_DB_USER="$FMONITOR_MIGRATION_DB_USER" FMONITOR_DB_PASSWORD="$FMONITOR_MIGRATION_DB_PASSWORD"; \
  docker run --rm --network "${COMPOSE_PROJECT_NAME}_default" --user 0:0 --entrypoint sh \
    -e FMONITOR_DB_HOST -e FMONITOR_DB_PORT -e FMONITOR_DB_NAME -e FMONITOR_DB_USER \
    -e FMONITOR_DB_PASSWORD -e FMONITOR_PROCESS_TABLE_PREFIX -e FMONITOR_LEGACY_TABLE_PREFIX \
    -e FMONITOR_SESSION_INSTANCE -e FMONITOR_YII_COOKIE_VALIDATION_KEY -e FMONITOR_YII_IDENTITY_KEY \
    -e FMONITOR_TRUSTED_REQUEST_HOST -e FMONITOR_TRUSTED_REQUEST_SCHEME \
    -e FMONITOR_SESSION_STATE_ROOT=/home/fmonitor/.local/state/fmonitor2 \
    -e FMONITOR_YII_SESSION_PATH=/home/fmonitor/.local/state/fmonitor2/yii-sessions \
    -e FMONITOR_ARTIFACT_STORAGE_ROOT=/home/fmonitor/.local/state/fmonitor2/artifacts \
    -e FMONITOR_ORIGINAL_DB_PASSWORD_FILE=/private/database-password \
    -e FMONITOR_ORIGINAL_SAFE_LOG_FILE=/home/fmonitor/.local/state/fmonitor2/log/original-safe.jsonl \
    --mount "type=volume,source=${COMPOSE_PROJECT_NAME}_state,target=/home/fmonitor/.local/state,volume-nocopy" \
    --mount "type=bind,source=$canonical,target=/source-bundle,readonly" \
    --mount "type=bind,source=$password_dir,target=/source-private,readonly" \
    --tmpfs /private:mode=0700 "$FMONITOR_RUNTIME_IMAGE" -c \
    'set -eu; install -d -m 0700 -o 10001 -g 10001 /trusted/bundle; cp -p /source-bundle/database.sql /source-bundle/manifest.json /source-bundle/state.tar /trusted/bundle/; cp -p /source-private/database-password /private/database-password; chown 10001:10001 /trusted/bundle/* /private /private/database-password; exec setpriv --reuid=10001 --regid=10001 --clear-groups php bin/fmonitor2-runtime-recovery.php "$@"' -- \
    restore --bundle /trusted/bundle --target-state-root /home/fmonitor/.local/state/fmonitor2 \
    --source-commit "$source" --image-reference "$source_image" --image-id "$source_image_id" ); then
    rm -rf "$password_dir"
    note 'Restore failed; target writers remain stopped.' >&2
    return 1
  fi
  rm -rf "$password_dir"
  dc --profile deployment run --rm prepare
  stage_integrations
  dc --profile deployment run --rm --entrypoint php prepare bin/fmonitor2-runtime-check.php
  start_services; receipt installed
}

release_cmd(){
  [[ -n $ARG_PATH && $ARG_PATH == /* && ! -e $ARG_PATH && ! -L $ARG_PATH ]] || fail OUTPUT
  lock; prereq
  if [[ ${FMONITOR_IMAGE_MODE} == build && -f ${FMONITOR_DEPLOY_STATE_DIR}/installed ]]; then installed; installed_image; IMAGE_ID=$(sed -n 's/^image_id=//p' "${FMONITOR_DEPLOY_STATE_DIR}/installed"); else image; fi
  local stage="$ARG_PATH.stage.$$.$RANDOM" db_image=$FMONITOR_DATABASE_IMAGE db_image_id app_platform db_platform
  mkdir -m 700 "$stage"; docker image inspect "$db_image" >/dev/null 2>&1 || fail FMONITOR_DATABASE_IMAGE
  db_image_id=$(docker image inspect "$db_image" --format '{{.Id}}') || fail OUTPUT
  app_platform=$(docker image inspect "$IMAGE_ID" --format '{{.Os}}/{{.Architecture}}') || fail OUTPUT
  db_platform=$(docker image inspect "$db_image_id" --format '{{.Os}}/{{.Architecture}}') || fail OUTPUT
  [[ $db_image_id =~ ^sha256:[0-9a-f]{64}$ && $app_platform =~ ^[a-z0-9]+/[a-z0-9_]+$ \
      && $db_platform =~ ^[a-z0-9]+/[a-z0-9_]+$ && $app_platform == "$db_platform" ]] || fail OUTPUT
  docker save -o "$stage/images.tar" "$FMONITOR_RUNTIME_IMAGE" "$IMAGE_ID" "$db_image" "$db_image_id" || fail OUTPUT
  [[ $(docker image inspect "$FMONITOR_RUNTIME_IMAGE" --format '{{.Id}}') == "$IMAGE_ID" \
      && $(docker image inspect "$db_image" --format '{{.Id}}') == "$db_image_id" ]] || fail OUTPUT
  mkdir -m 700 "$stage/deploy" || fail OUTPUT
  docker run --rm --network none --user 0:0 --entrypoint sh \
    --mount "type=bind,source=$stage,target=/output" "$IMAGE_ID" -c \
    'set -eu; cp -R /workspace/fmonitor-2/deploy/production /output/deploy/production; cp /workspace/fmonitor-2/deploy/production/release.Makefile /output/Makefile' || fail OUTPUT
  recovery_host_ownership "$stage" "$IMAGE_ID" || fail OUTPUT
  printf '{"formatVersion":"fmonitor-production-release-v1","source":"%s","applicationImage":"%s","applicationImageId":"%s","applicationPlatform":"%s","databaseImage":"%s","databaseImageId":"%s","databasePlatform":"%s"}\n' \
    "$FMONITOR_SOURCE_REVISION" "$FMONITOR_RUNTIME_IMAGE" "$IMAGE_ID" "$app_platform" "$db_image" "$db_image_id" "$db_platform" >"$stage/release.json"
  printf 'FMONITOR_RUNTIME_IMAGE=%s\nFMONITOR_SOURCE_REVISION=%s\nFMONITOR_IMAGE_ARCHIVE_SHA256=%s\nFMONITOR_APPLICATION_IMAGE_ID=%s\nFMONITOR_DATABASE_IMAGE=%s\nFMONITOR_DATABASE_IMAGE_ID=%s\nFMONITOR_APPLICATION_PLATFORM=%s\nFMONITOR_DATABASE_PLATFORM=%s\n' \
    "$FMONITOR_RUNTIME_IMAGE" "$FMONITOR_SOURCE_REVISION" "$(sha256sum "$stage/images.tar" | awk '{print $1}')" "$IMAGE_ID" "$db_image" "$db_image_id" "$app_platform" "$db_platform" >"$stage/release.defaults"
  (cd "$stage"; find deploy -type f -print0 | LC_ALL=C sort -z | xargs -0 sha256sum; sha256sum Makefile images.tar release.json release.defaults) >"$stage/SHA256SUMS"
  find "$stage" -type d -exec chmod 700 {} +; find "$stage" -type f -exec chmod 600 {} +
  mv -n "$stage" "$ARG_PATH"
  [[ ! -e $stage ]] || { rm -rf "$stage"; fail OUTPUT; }
  note "Release created: $ARG_PATH"
}
