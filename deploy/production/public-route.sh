#!/usr/bin/env bash
# This address is an upstream of the corporate proxy, not a default for other sites.
public_route_config(){
  FMONITOR_ROUTER_IPV4=
  if [[ $COMPOSE_PROJECT_NAME == fm2-prod-fm && $FMONITOR_TRUSTED_REQUEST_HOST == fm.shlz.ru &&
        $FMONITOR_TRUSTED_REQUEST_SCHEME == https && $FMONITOR_HTTP_PORT == 8093 ]]; then
    FMONITOR_ROUTER_IPV4=192.168.0.6
  fi
  export FMONITOR_ROUTER_IPV4
}

# Never log response headers, cookies or the error page. Only an actual HTTP 502
# can lead to repair; DNS, TLS, redirects and unexpected content fail closed.
public_probe(){
  local response status headers body attempt rc
  for attempt in 1 2 3; do
    if response=$(curl -q -sS --noproxy '*' --proto '=https' --connect-timeout 4 --max-time 10 \
        --max-filesize 65536 -i -w '\n%{http_code}' https://fm.shlz.ru/health/ready); then
      break
    else
      rc=$?
    fi
    # Retry DNS lookup failures and timeouts, never certificate or HTTP errors.
    [[ $attempt != 3 && ( $rc == 6 || $rc == 28 ) ]] || return 1
    sleep "$attempt"
  done
  status=${response##*$'\n'}
  if [[ $status == 502 ]]; then printf '502\n'; return; fi
  [[ $status == 200 ]] || return 1
  response=${response%$'\n'*}; response=${response//$'\r'/}
  headers=${response%%$'\n\n'*}; body=${response#*$'\n\n'}
  [[ ${body%$'\n'} == '{"ok":true}' ]] || return 1
  if [[ $HYBRID == true ]]; then
    grep -iqx "X-FM-Slot: ${PREFIX}web" <<<"$headers" || return 1
  fi
  printf '200\n'
}

# Docker network inspect uses full IDs. Refuse ambiguous, foreign or one-off
# containers, even when their service labels resemble those of this project.
public_service_id(){
  local service=$1 expected=$2 id metadata
  id=$(dc ps -aq "$service") || return 1
  [[ $id =~ ^[0-9a-f]{12,64}$ ]] || return 1
  metadata=$(docker inspect --format '{{.Id}} {{.Image}} {{index .Config.Labels "com.docker.compose.project"}} {{index .Config.Labels "com.docker.compose.service"}} {{index .Config.Labels "com.docker.compose.oneoff"}}' "$id") || return 1
  id=${metadata%% *}
  [[ $id =~ ^[0-9a-f]{64}$ && $metadata == "$id $expected $COMPOSE_PROJECT_NAME $service False" ]] || return 1
  printf '%s\n' "$id"
}

public_owner(){
  local inventory id cidr found=
  inventory=$(docker network inspect "${COMPOSE_PROJECT_NAME}_default" --format '{{range $id, $c := .Containers}}{{println $id $c.IPv4Address}}{{end}}') || return 1
  [[ -n $inventory ]] || return 1
  while read -r id cidr; do
    [[ $id =~ ^[0-9a-f]{64}$ && $cidr == */* ]] || return 1
    if [[ ${cidr%/*} == "$FMONITOR_ROUTER_IPV4" ]]; then
      [[ -z $found ]] || return 1
      found=$id
    fi
  done <<<"$inventory"
  printf '%s\n' "$found"
}

public_repair_plan(){
  local router state holder service
  HOLDER_ID=; HOLDER_SERVICE=
  hybrid_no_oneoffs && hybrid_probe "$PREFIX" "$LIVE" || return 1
  router=$(public_service_id router "$ROUTER_IMAGE") || return 1
  state=$(docker inspect --format '{{.State.Status}}' "$router") || return 1
  holder=$(public_owner) || return 1
  [[ $holder != "$router" ]] || return 1
  case $state in
    running) hybrid_public "$PREFIX" || return 1;;
    exited|created) ;;
    *) return 1;;
  esac
  if [[ -z $holder ]]; then [[ $state != running ]]; return; fi
  [[ $FMONITOR_JOBS_ENABLED == true ]] || return 1
  for service in jobs-worker jobs-scheduler jobs-mail; do
    if [[ $service == jobs-mail && ${FMONITOR_JOBS_MODE:-single} != split ]]; then continue; fi
    if [[ $(public_service_id "$service" "$LIVE") == "$holder" ]]; then
      service_healthy "$service" || return 1
      # Do not displace a service with its own address reservation or a
      # second network. It might be unable to restart after the handoff.
      local allocation
      allocation=$(docker inspect --format '{{len .NetworkSettings.Networks}}:{{range .NetworkSettings.Networks}}{{with .IPAMConfig}}{{.IPv4Address}}{{end}}{{end}}' "$holder") || return 1
      [[ $allocation == '1:' ]] || return 1
      HOLDER_ID=$holder; HOLDER_SERVICE=$service
      return 0
    fi
  done
  return 1
}

public_move_router()(
  # The parent retains the project lock. Return the exact same job container
  # even on a failed router start; never recreate a worker from another image.
  if [[ -n $HOLDER_ID ]]; then
    [[ $(public_owner) == "$HOLDER_ID" ]] || return 1
    trap 'docker start "$HOLDER_ID" >/dev/null || exit 1' EXIT
    docker stop -t 90 "$HOLDER_ID" >/dev/null || return 1
    [[ $(docker inspect --format '{{.State.ExitCode}}' "$HOLDER_ID") == 0 ]] || return 1
  fi
  local remaining
  remaining=$(public_owner) || return 1
  [[ -z $remaining ]] || return 1
  dc up -d --wait --no-deps --pull never --force-recreate router || return 1
)

public_confirm(){
  local router attempt
  router=$(public_service_id router "$ROUTER_IMAGE") || return 1
  [[ $(public_owner) == "$router" ]] || return 1
  for ((attempt=0; attempt<12; attempt++)); do
    if [[ -z $HOLDER_SERVICE ]] || service_healthy "$HOLDER_SERVICE"; then
      if hybrid_health && [[ $(public_probe) == 200 ]]; then return 0; fi
    fi
    sleep 3
  done
  return 1
}

public_check(){
  lock; prereq; public_check_locked
}

public_check_locked(){
  installed; installed_image
  [[ -n $FMONITOR_ROUTER_IPV4 ]] || fail public-target
  local marker=$HD/public-route.attempt status HOLDER_ID='' HOLDER_SERVICE=''
  status=$(public_probe) || fail public-response
  if [[ $status == 502 ]]; then
    sleep 2
    status=$(public_probe) || fail public-response
  fi
  case $status in
    200) health || fail internal-health;;
    502)
      [[ $HYBRID == true && $PHASE == stable ]] || fail public-502
      [[ ! -e $marker && ! -L $marker ]] || fail public-repair-already-attempted
      public_repair_plan || fail public-502-unconfirmed
      [[ $(public_probe) == 502 ]] || fail public-response-changed
      mkdir -m 700 "$marker" || fail public-repair-marker
      hybrid_audit "public-502,holder=${HOLDER_SERVICE:-none}"
      public_move_router || fail public-repair
      public_confirm || fail public-recheck
      hybrid_audit public-recovered;;
    *) fail public-response;;
  esac
  if [[ -d $marker ]]; then
    if [[ $FMONITOR_JOBS_ENABLED == true ]]; then
      service_healthy jobs-worker && service_healthy jobs-scheduler || fail public-jobs
      if [[ ${FMONITOR_JOBS_MODE:-single} == split ]]; then service_healthy jobs-mail || fail public-jobs; fi
    fi
    rmdir "$marker" || fail public-repair-marker
  fi
  note 'Public HTTPS readiness OK.'
}
