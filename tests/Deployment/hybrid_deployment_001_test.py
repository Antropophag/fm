#!/usr/bin/env python3
"""Exercise production orchestration without Docker or host mutations."""
from pathlib import Path
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]


def shell(body):
    with tempfile.TemporaryDirectory() as tmp:
        return subprocess.run(['bash', '-eu', '-c', body, 'test', tmp], cwd=ROOT,
                              check=True, text=True, capture_output=True).stdout.splitlines()


fixture = '''
source deploy/production/recovery.sh
FMONITOR_DEPLOY_STATE_DIR=$1; FMONITOR_BACKUP_ROOT=$1; ENV_FILE=$1/config
touch "$ENV_FILE"; echo source=old > "$1/installed"
FMONITOR_SOURCE_REVISION=new; FMONITOR_RUNTIME_IMAGE=new
lock(){ :; }; prereq(){ :; }; installed(){ :; }; installed_database_image(){ :; }
image(){ IMAGE_ID=new; }; docker(){ echo old; }
backup_core(){ echo backup; [[ $result == ok ]]; }
receipt(){ echo "$1"; }; provision(){ echo migrate; }; start_services(){ echo ready; }
qualify_integrations(){ :; }
'''
assert shell(fixture + 'result=ok; update_cmd') == ['backup','updating','migrate','ready','installed']
assert shell(fixture + 'result=error; if update_cmd; then exit 1; fi') == ['backup']
assert shell(fixture + '''
echo state=installed > "$1/installed"; installed_image(){ echo verified; }; resume_update_cmd
''') == ['verified']
assert shell(fixture + '''
dc(){ if [[ $1 == ps ]]; then if [[ ! -e $1.flag ]]; then printf '%s\\n' web php jobs-worker jobs-scheduler; fi; else echo "$2" >> trace; [[ $2 != php ]] || touch ps.flag; fi; }
cd "$1"; recovery_stop_writers running; printf '%s\\n' "${running[@]}"
''') == ['jobs-scheduler','jobs-worker','web','php']

policy = 'source deploy/production/hybrid.sh\nsource deploy/production/nightly.sh\n'
assert shell(policy + '''
export HYBRID_TEST=1 FMONITOR_FAST=true
decide(){ hybrid_mode "$@"; echo "$MODE"; }
decide compatible unchanged a b
hybrid_policy(){ [[ $1 == a && $2 == b ]]; }
decide unknown unchanged a b
decide compatible migration a b
decide compatible unchanged c b
decide compatible unchanged a b
nightly_fresh 1700000000 1700086400
for timestamp in 1700086401 1699999999 invalid; do
  if nightly_fresh 1700000000 "$timestamp"; then exit 1; fi
done
for bad in unknown 0 -1 1024; do
  if hybrid_capacity "$bad" 9999999 || hybrid_capacity 9999999 "$bad"; then exit 1; fi
done
hybrid_capacity 524288 2097152
''') == ['maintenance'] * 4 + ['fast']

assert shell(policy + '''
HD=$1; pairs=$HD/compatible-sources
left_id=sha256:$(printf '%064d' 1); right_id=sha256:$(printf '%064d' 2)
a=$(printf '%040d' 1); b=$(printf '%040d' 2)
regular_private(){ [[ -f $1 && ! -L $1 ]]; }
docker(){ if [[ $3 == "$left_id" ]]; then echo "$a"; else echo "$b"; fi; }
hybrid_schema(){ echo "${1#sha256:}"; }
if hybrid_compatible "$left_id" "$right_id"; then exit 1; fi
echo "$a $b" > "$pairs"
# Approval cannot override a schema change.
if hybrid_compatible "$left_id" "$right_id"; then exit 1; fi
hybrid_schema(){ printf '%064d' 1; }
hybrid_compatible "$right_id" "$left_id"
''') == []

# Interrupted transitions must reconcile the serving version, not toggle blindly.
resume = policy + '''
HD=$1; ENV_FILE=$1/env; touch "$ENV_FILE"
echo "config_hash=$(sha256sum "$ENV_FILE" | awk '{print $1}')" > "$HD/installed"
installed(){ :; }; verify_receipt_images(){ :; }; fail(){ echo "$1"; exit 64; }
ACTIVE=blue; BLUE_IMAGE=a; GREEN_IMAGE=b; hybrid_select
hybrid_jobs(){ echo jobs; }; hybrid_save(){ echo "$1"; }
hybrid_check_active(){ echo checked; }; hybrid_use(){ echo "$1"; }
hybrid_public(){ [[ $1 == "$route" ]]; }; hybrid_return(){ echo return; }
'''
assert shell(resume + 'PHASE=preparing; hybrid_resume') == ['checked','blue','jobs','stable']
assert shell(resume + 'PHASE=switching; route=green-; hybrid_resume') == ['return']
assert shell(resume + 'PHASE=switching; route=unknown; (hybrid_resume) || test $? = 64') == ['unknown-route']
assert shell(resume + 'echo drift > "$ENV_FILE"; PHASE=preparing; (hybrid_resume) || test $? = 64') == ['config-drift']
assert shell(resume + '''
lock(){ :; }; prereq(){ :; }; installed_image(){ :; }; HYBRID=true; RETURNABLE=yes
GEN=3; EXPECTED_GENERATION=3; EXPECTED_SOURCE=abc; FMONITOR_SOURCE_REVISION=abc
(hybrid_rollback) || test $? = 64
''') == ['checked','compatibility']
assert shell(policy + '''
COMPOSE_PROJECT_NAME=fixture; docker(){ echo True; }
if hybrid_no_oneoffs; then exit 1; fi
docker(){ echo 'green-php False'; }
if hybrid_quiet; then exit 1; fi
docker(){ printf 'router False\\ndb False\\n'; }; hybrid_quiet
''') == []
