#!/usr/bin/env python3
"""Exercise production orchestration without Docker or host mutations."""
from pathlib import Path
import runpy
from unittest.mock import patch
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]


def shell(body):
    with tempfile.TemporaryDirectory() as tmp:
        return subprocess.run(['bash', '-eu', '-c', body, 'test', tmp], cwd=ROOT,
                              check=True, text=True, capture_output=True).stdout.splitlines()


# Stream the same pure readers as the deployment, without walking a host filesystem.
reader, separator, _ = (ROOT / 'deploy/production/compatibility.php').read_text().partition('function runtimeFingerprint(')
assert separator
# The host CLI (unlike the runtime image) may load tokenizer via php.ini.
subprocess.run(['php'], text=True, check=True, input=reader + r'''
$view = 'app/YiiRuntime/Views/sample.php';
$js = 'app/YiiRuntime/Assets/sample.js';
function compareSurface(string $name, string $input, bool $expected): void {
    $changed = str_replace('Старое', 'Новое', $input);
    if ($changed === $input || (pairSurface($name, $input) === pairSurface($name, $changed)) !== $expected) {
        throw new RuntimeException($input);
    }
}
foreach (['<th scope="col">Старое</th>', '<p class="hint" role="status">Старое</p>',
          '<span>Старое</span>', '<legend>Старое</legend>'] as $copy) compareSurface($view, $copy, true);
foreach (['<option>Старое</option>', '<input value="<p>Старое</p>">', '<a href="Старое">link</a>',
          '<p data-key="x">Старое</p>', '<p><?= "Старое" ?></p>', '<!-- <p>Старое</p> -->',
          '<input value="<?= $v ?><p>Старое</p>">', '<script>"<span>Старое</span>"</script>',
          '<textarea><span>Старое</span></textarea>', '<p class="Старое">hint</p>',
          '<select><option><span>Старое</span></option></select>', '<button><span>Старое</span></button>',
          '<dt>Старое</dt>', '<h3 class="proof">Старое</h3>'] as $wire) compareSurface($view, $wire, false);
if (viewSurface('<?php echo $x;') !== viewSurface('<?php echo   $x;') ||
    viewSurface('<?php echo $x;') === viewSurface('<?php echo $y;')) throw new RuntimeException('PHP tokens');
compareSurface($js, '  notice.textContent = "Старое";', true);
foreach (['node.value = "Старое";', 'fetch("Старое");', 'node.innerHTML = "Старое";',
          'node.textContent = `Старое`;', 'node.textContent = "Старое" + value;',
          "node.textContent = 'Старое';\nif (node.textContent === 'retry') retry();",
          "const html = `\nnode.textContent = 'Старое';\n`;", "/*\nnode.textContent = 'Старое';\n*/"] as $wire) compareSurface($js, $wire, false);
compareSurface('app/YiiRuntime/Assets/field-offline-store.js', 'node.textContent = "Старое";', false);
$path = 'app/Otiz/OtizCalculationReportFilter.php';
$original = file_get_contents($path);
$old = <<<'PHP'
if ($selected['excludeDismissed'] && ($recipient['employment'] ?? null) === 'dismissed') continue;
            if ($selected['onlyReserved'] && $reserved <= 0) continue;
PHP;
$merged = <<<'PHP'
if (($selected['onlyReserved'] && !($reserved > 0)) || ($selected['excludeDismissed'] && ($recipient['employment'] ?? null) === 'dismissed')) continue;
PHP;
$candidate = str_replace($old, $merged, $original, $count);
if ($count !== 1 || pairSurface($path, $original) !== pairSurface($path, $candidate)) throw new RuntimeException('pure predicate');
$wrong = str_replace('$reserved <= 0', '$reserved > 0', $original);
if (pairSurface($path, $wrong) !== pairSurface($path, $original)) throw new RuntimeException('behavioral test fixture');
$mix = str_replace('$amount < 0', '$amount < 1', $candidate);
if (pairSurface($path, $mix) === pairSurface($path, $original)) throw new RuntimeException('uncovered change');
foreach (['file_put_contents("out", "x")', '$reserved = 0', '$reserved++', '$reserved > 1',
          '$selected["other"]', '$reserved()', '($reserved > 0)()', 'true /* extra */'] as $unsafe) {
    $changed = str_replace('$reserved > 0', $unsafe, $candidate);
    if (pairSurface($path, $original) === pairSurface($path, $changed)) throw new RuntimeException($unsafe);
}
''', cwd=ROOT)

# A pure but wrong predicate passes the shape check; the behavioral check must veto it.
probe, separator, _ = (ROOT / 'deploy/production/pair-probe.php').read_text().partition("require 'app/autoload.php';")
assert separator
source = (ROOT / 'app/Otiz/OtizCalculationReportFilter.php').read_text()
with tempfile.TemporaryDirectory() as work:
    candidate = Path(work) / 'filter.php'
    for replacement, expected in [('$reserved <= 0', 0), ('!($reserved > 0)', 0), ('$reserved > 0', 22)]:
        candidate.write_text(source.replace('$reserved <= 0', replacement))
        check = subprocess.run(['php', '--', str(candidate)], text=True,
                               input=probe + 'require $argv[1]; exit(reportFilterContract() ? 0 : 22);')
        assert check.returncode == expected, replacement

fixture = '''
source deploy/production/recovery.sh
FMONITOR_DEPLOY_STATE_DIR=$1; FMONITOR_BACKUP_ROOT=$1; ENV_FILE=$1/config
touch "$ENV_FILE"; echo source=old > "$1/installed"
FMONITOR_SOURCE_REVISION=new; FMONITOR_RUNTIME_IMAGE=new
lock(){ :; }; prereq(){ :; }; installed(){ :; }; installed_database_image(){ :; }
image(){ IMAGE_ID=new; }; docker(){ echo old; }
COMPOSE_PROJECT_NAME=fixture
backup_core(){ echo backup; [[ $result == ok ]]; }
recovery_verify_bundle(){ echo verify; [[ ${corrupt:-no} == no ]]; }
receipt(){ echo "$1"; }; provision(){ echo migrate; }; start_services(){ echo ready; }
qualify_integrations(){ :; }
rotate_after_success(){ echo rotate; }
note(){ echo "$1"; }
'''
assert shell(fixture + 'result=ok; update_cmd') == ['backup','verify','updating','migrate','ready','installed','UPDATE_INSTALL OK','rotate','BACKUP_ROTATION OK']
assert shell(fixture + '''
rotate_after_success(){ echo rotation-failed; return 1; }
note(){ :; }; public_check_locked(){ echo public-check; }
result=ok; if update_cmd; then exit 1; fi
''') == ['backup','verify','updating','migrate','ready','installed','rotation-failed','public-check']
assert shell(fixture + '''
stop_all_writers(){ :; }; note(){ :; }; provision(){ return 1; }
result=ok; if update_cmd; then exit 1; fi
''') == ['backup','verify','updating','failed']
assert shell(fixture + 'result=ok; corrupt=yes; if update_cmd; then exit 1; fi') == ['backup','verify']
assert shell(fixture + 'result=error; if update_cmd; then exit 1; fi') == ['backup']
assert shell(fixture + '''
echo state=installed > "$1/installed"; installed_image(){ echo verified; }; resume_update_cmd
''') == ['verified']
assert shell(fixture + '''
dc(){ if [[ $1 == ps ]]; then if [[ ! -e $1.flag ]]; then printf '%s\\n' web php jobs-worker jobs-scheduler jobs-mail; fi; else echo "$2" >> trace; [[ $2 != php ]] || touch ps.flag; fi; }
drain_jobs(){ :; }
cd "$1"; recovery_stop_writers running; printf '%s\\n' "${running[@]}"
''') == ['jobs-scheduler','jobs-worker','jobs-mail','web','php']

drain = r'''
source deploy/production/hybrid.sh
source deploy/production/recovery.sh
cd "$1"
hybrid_no_oneoffs(){ :; }
note(){ :; }
drain_inventory(){ printf '%s\n' scheduler worker mail; }
drain_control(){
    echo "$1 $2" >> trace
    if [[ $2 == cancel ]]; then return 0; fi
    if [[ $1 == worker && ! -f settled ]]; then echo waiting; else echo idle; fi
}
dc(){ echo "unexpected $*"; return 1; }
'''
assert shell(drain + '''
sleep(){ touch settled; }
drain_jobs
cat trace
''') == ['scheduler poll','worker poll','mail poll'] * 2
assert shell(drain + '''
sleep(){ SECONDS=$((SECONDS+301)); }
if recovery_stop_writers running; then exit 1; fi
grep cancel trace
''') == ['scheduler cancel','worker cancel','mail cancel']
assert shell(drain + '''
drain_control(){ if [[ $2 == cancel ]]; then echo "$1" >> trace; else echo unknown; fi; }
if hybrid_stop_jobs; then exit 1; fi
cat trace
''') == ['scheduler','worker','mail']
assert shell(drain + '''
hybrid_no_oneoffs(){ return 1; }
if hybrid_stop_jobs; then exit 1; fi
test ! -e trace
''') == []

public = fixture + '''
source deploy/production/public-route.sh
HD=$1; HYBRID=true; PHASE=stable; PREFIX=; LIVE=active; ROUTER_IMAGE=image
COMPOSE_PROJECT_NAME=fm2-prod-fm; FMONITOR_TRUSTED_REQUEST_HOST=fm.shlz.ru
FMONITOR_TRUSTED_REQUEST_SCHEME=https; FMONITOR_HTTP_PORT=8093; FMONITOR_JOBS_ENABLED=true
public_route_config; test "$FMONITOR_ROUTER_IPV4" = 192.168.0.6
installed_image(){ :; }; health(){ :; }; sleep(){ :; }; note(){ :; }
fail(){ echo "$1"; exit 64; }; hybrid_audit(){ :; }; service_healthy(){ :; }
hybrid_no_oneoffs(){ :; }; hybrid_probe(){ :; }; hybrid_public(){ :; }
public_service_id(){ echo "$1"; }; public_owner(){ echo "$owner"; }
docker(){ if [[ $4 == router ]]; then echo "$router_state"; else echo "$fixture_allocation"; fi; }
public_move_router(){ echo repair; return 1; }
router_state=running; owner=jobs-worker
'''
assert shell(public + '''
curl(){ printf 'HTTP/1.1 200 OK\\r\\nX-FM-Slot: %s\\r\\n\\r\\n%s\\n200' "$slot" "$payload"; }
slot=web; payload='{"ok":true}'; public_check
slot=green-web; (public_check) || test $? = 64
slot=web; payload='{"ok":false}'; (public_check) || test $? = 64
sleep(){ :; }
curl(){
  echo try >>"$HD/attempts"
  case $(wc -l <"$HD/attempts") in
    *1) return 6;;
    *2) return 28;;
  esac
  printf 'HTTP/1.1 200 OK\\r\\nX-FM-Slot: web\\r\\n\\r\\n{"ok":true}\\n200'
}
public_check
test "$(wc -l <"$HD/attempts")" -eq 3
curl(){ echo try >>"$HD/attempts"; return 60; }; (public_check) || test $? = 64
test "$(wc -l <"$HD/attempts")" -eq 4
curl(){ echo try >>"$HD/attempts"; return 28; }; (public_check) || test $? = 64
test "$(wc -l <"$HD/attempts")" -eq 7
curl(){ printf 'gateway\\n503'; }; (public_check) || test $? = 64
COMPOSE_PROJECT_NAME=other; public_route_config; (public_check) || test $? = 64
''') == ['public-response'] * 5 + ['public-target']
assert shell(public + '''
public_probe(){ echo 502; }
for owner in db php web green-web foreign router ''; do (public_check) || test $? = 64; done
owner=jobs-worker; fixture_allocation=1:192.168.0.6; (public_check) || test $? = 64
fixture_allocation=1:; (public_check) || test $? = 64
(public_check) || test $? = 64
public_probe(){ echo 200; }; public_check; test ! -e "$HD/public-route.attempt"
owner=''; router_state=exited; public_probe(){ echo 502; }; (public_check) || test $? = 64
''') == ['public-502-unconfirmed'] * 8 + ['repair','public-repair','public-repair-already-attempted','repair','public-repair']

policy = 'source deploy/production/hybrid.sh\nsource deploy/production/nightly.sh\n'

observer = runpy.run_path(str(ROOT / 'deploy/production/pair-observer.py'))
minimum = 2 * 1024**2
assert observer['capacity'](minimum, minimum, 2, 1)
for limits in [(0, minimum, 2, 0), (minimum, 0, 2, 0), (minimum, minimum, 1, 0), (minimum, minimum, 2, 1.5)]:
    assert not observer['capacity'](*limits)
assert observer['observe']('bad', 'other', 'db', 0) == 'invalid-images'
with patch('subprocess.run') as run:
    run.side_effect = [subprocess.TimeoutExpired('docker', 1), None, None, subprocess.CompletedProcess([], 0, b'')]
    try:
        observer['drill']('old', 'new', 'db', float('inf'))
        raise AssertionError('timeout should not pass')
    except subprocess.TimeoutExpired:
        pass
    commands = [call.args[0] for call in run.call_args_list]
    assert '--network=none' in commands[0] and '--memory=512m' in commands[0]
    name = commands[0][commands[0].index('--name') + 1]
    assert commands[1:3] == [['docker', 'rm', '-fv', name + suffix] for suffix in ('-cli', '')]

assert shell(policy + '''
HD=$1; ROOT=$PWD; FMONITOR_DATABASE_IMAGE_ID=db; ENV_FILE=$1/installed.env
echo 'TEST=1' > "$ENV_FILE"; hash=$(sha256sum "$ENV_FILE" | awk '{print $1}')
python3(){ echo "$3 $4 $5" >> "$HD/calls"; return 1; }
note(){ :; }; hybrid_audit(){ :; }
hybrid_compatible(){ COMPATIBILITY_REASON=$reason; CHANGES=report-filter; return 1; }
reason=runtime-changed
hybrid_choose old new "$hash" "$hash"
test "$MODE" = maintenance
reason=schema-changed
hybrid_choose old new "$hash" "$hash"
test "$MODE" = maintenance
hybrid_changes a:b:c:d:e:f:g:h:i:j a:B:c:d:e:f:g:h:i:X
test "$CHANGES" = report-filter
cat "$HD/calls"
''') == ['old new db']

assert shell(policy + '''
HD=$1; ROOT=$PWD; GEN=4; ENV_FILE=$1/installed.env
old=sha256:$(printf '%064d' 1); new=sha256:$(printf '%064d' 2)
FMONITOR_DATABASE_IMAGE_ID=sha256:$(printf '%064d' 3)
echo "database_image_id=$FMONITOR_DATABASE_IMAGE_ID" > "$HD/installed"
echo TEST=1 > "$ENV_FILE"; hash=$(sha256sum "$ENV_FILE" | awk '{print $1}')
regular_private(){ [[ -f $1 && ! -L $1 ]]; }; note(){ :; }; hybrid_audit(){ :; }
nightly=yes; hybrid_policy(){ [[ $nightly == yes ]]; }
docker(){ if [[ $3 == "$old" ]]; then printf '%040d' 1; else printf '%040d' 2; fi; }
hybrid_schema(){ printf '%064d' 1; }
hybrid_fingerprint(){
  local n=1 surface=0
  if [[ $1 == "$new" ]]; then n=2; surface=$drift; fi
  printf '%064d:%064d:%064d:%064d:%064d:%064d:%064d:%064d:%064d:%064d:%064d' 0 "$n" 0 "$n" "$n" 0 0 0 0 "$n" "$surface"
}
python3(){ echo "verified-v2 $3 $4 $proof"; }
proof=$FMONITOR_DATABASE_IMAGE_ID; drift=1
choose(){ hybrid_choose "$old" "$new" "$hash" "$hash"; echo "$MODE:$MODE_REASON"; }
choose
drift=0; proof=foreign; choose
proof=$FMONITOR_DATABASE_IMAGE_ID; nightly=no; choose
nightly=yes; choose
GEN=5; hybrid_compatible "$new" "$old" reverse; test "$COMPATIBILITY" = verified-v2
if hybrid_compatible "$new" "$old"; then exit 1; fi
GEN=6; if hybrid_compatible "$new" "$old" reverse; then exit 1; fi
GEN=5; echo bad > "$(find "$HD" -name 'pair-v2-*')"
if hybrid_compatible "$new" "$old" reverse; then exit 1; fi
''') == ['maintenance:runtime-changed', 'maintenance:runtime-changed', 'maintenance:nightly-unverified', 'fast:verified-v2']
# A match before EOF must not break the producer's pipe or hide a later error.
assert shell(policy + r'''
set -o pipefail
LIVE=image PREFIX= FMONITOR_HTTP_PORT=8080 FMONITOR_TRUSTED_REQUEST_HOST=localhost
docker(){ echo 'image healthy'; }
dc(){
  if [[ $1 == ps ]]; then echo id; return; fi
  echo "{\"ok\":$ready}"
  printf '%1048576s' ''
  return "$exec_status"
}
curl(){
  printf 'X-FM-Slot: %s\r\n' "$slot"
  printf 'X-Padding: %1048576s\r\n' ''
  return "$curl_status"
}
ready=true slot=web exec_status=0 curl_status=0
hybrid_health
if ready=false hybrid_health; then exit 1; fi
if slot=green-web hybrid_health; then exit 1; fi
if exec_status=1 hybrid_health; then exit 1; fi
if curl_status=1 hybrid_health; then exit 1; fi
''') == []

assert shell(policy + '''
export HYBRID_TEST=1 FMONITOR_FAST=true
decide(){ hybrid_mode "$@"; echo "$MODE"; }
decide compatible unchanged a b
hybrid_policy(){ [[ $1 == a && $2 == b ]]; }
decide unknown unchanged a b
decide compatible migration a b
test "$MODE_REASON" = config
decide compatible unchanged c b
test "$MODE_REASON" = nightly-unverified
decide compatible unchanged a b
test "$MODE_REASON" = compatible
hybrid_changes p:r:j:v:s:h:d:e:o p:R:J:v:S:H:d:e:o
test "$CHANGES" = jobs+js+php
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
hybrid_fingerprint(){ echo same; }
if hybrid_compatible "$left_id" "$right_id"; then exit 1; fi
echo "$a $b" > "$pairs"
# Approval cannot override a schema change.
if hybrid_compatible "$left_id" "$right_id"; then exit 1; fi
test "$COMPATIBILITY_REASON:$CHANGES" = schema-changed:schema
hybrid_schema(){ printf '%064d' 1; }
rm "$pairs"
hybrid_compatible "$right_id" "$left_id"
test "$COMPATIBILITY:$CHANGES" = automatic:none
hybrid_fingerprint(){ echo "$1"; }
if hybrid_compatible "$left_id" "$right_id"; then exit 1; fi
test "$COMPATIBILITY_REASON" = runtime-changed
hybrid_fingerprint(){ return 1; }
if hybrid_compatible "$left_id" "$right_id"; then exit 1; fi
test "$COMPATIBILITY_REASON:$CHANGES" = fingerprint-unverified:unchecked
echo "$a $b" > "$pairs"
hybrid_compatible "$right_id" "$left_id"
test "$COMPATIBILITY" = compatible
''') == []

assert shell(policy + '''
sleep(){ :; }; note(){ :; }; calls=0
hybrid_health(){ calls=$((calls+1)); [[ $calls == 3 ]]; }
hybrid_wait_started; test "$calls" = 3
calls=0; hybrid_health(){ calls=$((calls+1)); return 1; }
if hybrid_wait_started; then exit 1; fi
test "$calls" = 10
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
