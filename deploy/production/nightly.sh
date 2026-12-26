#!/usr/bin/env bash
# Sourced by manage. The receipt is private host state, never an input from CI.
nightly_fresh(){
  [[ $1 =~ ^[1-9][0-9]{9}$ && $2 =~ ^[1-9][0-9]{9}$ ]] &&
    (( $2 >= $1 && $2 - $1 <= 86400 ))
}

nightly_still_fresh(){ nightly_fresh "${NIGHTLY_STARTED:-}" "$(date +%s)"; }

nightly_context(){
  # Stable across HTTP slots, but not across changes of data, project or configuration.
  {
    grep -E '^(project|database_image_id|database_id|state_id|secrets_id|network_id|identity_hash)=' "$HD/installed" || return 1
    hybrid_config_hash "$ENV_FILE" || return 1
  } | sha256sum | awk '{print $1}'
}

nightly_verify(){
  local record=$1 started name context source ref id digest extra dir
  regular_private "$record" && [[ -O $record ]] || return 1
  read -r started name context source ref id digest extra <"$record" || return 1
  [[ -z $extra && $source =~ ^[0-9a-f]{40}$ && $id =~ ^sha256:[0-9a-f]{64}$ &&
     $name =~ ^nightly-[0-9]{10}-[0-9]+$ && $name == "nightly-$started-"* &&
     $context =~ ^[0-9a-f]{64}$ && $digest =~ ^[0-9a-f]{64}$ ]] || return 1
  nightly_fresh "$started" "$(date +%s)" || return 1
  [[ $(nightly_context) == "$context" ]] || return 1
  dir=$FMONITOR_BACKUP_ROOT/$name
  [[ -d $dir && ! -L $dir && -O $dir && -d $dir/runtime && ! -L $dir/runtime ]] || return 1
  regular_private "$dir/private-manifest.json" && regular_private "$dir/restore.env" || return 1
  [[ $(sha256sum "$dir/private-manifest.json" | awk '{print $1}') == "$digest" ]] || return 1
  [[ $(docker image inspect "$ref" --format '{{.Id}}') == "$id" ]] || return 1
  recovery_verify_bundle "$dir/runtime" "$dir/restore.env" "$source" "$ref" "$id" "$COMPOSE_PROJECT_NAME" "$id" >/dev/null || return 1
  nightly_fresh "$started" "$(date +%s)" || return 1
  NIGHTLY_STARTED=$started
}

nightly_backup(){
  lock 20; prereq; installed; installed_image; verify_receipt_images
  [[ -z $ARG_PATH ]] || fail BACKUP
  if [[ $HYBRID == true ]]; then hybrid_check_active; fi
  local started name dir record context digest
  started=$(date +%s); name=nightly-$started-$$; dir=$FMONITOR_BACKUP_ROOT/$name
  record=$HD/nightly.new.$$
  IMAGE_ID=$(sed -n 's/^image_id=//p' "$HD/installed")
  context=$(nightly_context)
  # backup_core resumes the original writers before either expensive verification.
  backup_core "$dir" false "$IMAGE_ID" "$FMONITOR_SOURCE_REVISION" "$IMAGE_ID" "$FMONITOR_RUNTIME_IMAGE" || return 1
  health || return 1
  digest=$(sha256sum "$dir/private-manifest.json" | awk '{print $1}')
  (umask 077; printf '%s %s %s %s %s %s %s\n' "$started" "$name" "$context" "$FMONITOR_SOURCE_REVISION" \
    "$FMONITOR_RUNTIME_IMAGE" "$IMAGE_ID" "$digest" >"$record")
  if ! nightly_verify "$record" || ! recovery_verify_runtime "$dir/runtime" "$FMONITOR_SOURCE_REVISION" "$FMONITOR_RUNTIME_IMAGE" "$IMAGE_ID" ||
      ! nightly_fresh "$started" "$(date +%s)"; then
    rm -f "$record"; fail BACKUP
  fi
  mv "$record" "$HD/nightly"
  note 'Nightly backup verified; maximum age 86400 seconds.'
  rotate_after_success "$dir"
}
