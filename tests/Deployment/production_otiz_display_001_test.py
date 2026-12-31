#!/usr/bin/env python3
"""Validate opt-in and render production Compose without starting services."""
import json
import os
from pathlib import Path
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]
DEPLOY = ROOT / 'deploy/production'
ENV = {k: v for k, v in os.environ.items() if not k.startswith(('FMONITOR_', 'COMPOSE_'))}
FLAG = 'FMONITOR_OTIZ_DISPLAY_ENABLED'
KEY = 'FMONITOR_OTIZ_DISPLAY_KEY'
DIR = 'FMONITOR_OTIZ_DISPLAY_DIR'
SECRET = '10a9' * 16


def run(*args):
    return subprocess.run(args, cwd=ROOT, env=ENV, capture_output=True, text=True, timeout=20)


def check(values, valid):
    cfg.write_text(''.join(f'{key}={value}\n' for key, value in values.items()))
    result = run('bash', DEPLOY/'manage', 'check-config', '--env-file', cfg)
    assert (result.returncode == 0) == valid, 'unexpected operator configuration result'
    assert SECRET not in result.stdout + result.stderr


def services():
    result = run('docker', 'compose', '--env-file', cfg, '-f', DEPLOY/'compose.yaml',
                 '--profile', '*', 'config', '--format', 'json')
    assert result.returncode == 0, 'production Compose rendering failed'
    return json.loads(result.stdout)['services']


with tempfile.TemporaryDirectory(prefix='fm2-otiz-config-') as tmp:
    cfg = Path(tmp)/'runtime.env'
    assert run('bash', DEPLOY/'manage', 'env-init', '--env-file', cfg).returncode == 0
    data = dict(line.split('=', 1) for line in cfg.read_text().splitlines() if line and not line.startswith('#'))
    assert data.pop(FLAG) == 'false' and data.pop(KEY) == ''
    data.update(FMONITOR_IMAGE_MODE='local', FMONITOR_RUNTIME_IMAGE='fmonitor2-runtime:fixture',
                FMONITOR_SOURCE_REVISION='a'*40, FMONITOR_TRUSTED_REQUEST_HOST='example.test',
                FMONITOR_PUBLIC_BASE_URL='https://example.test', FMONITOR_INITIAL_OWNER_EMAIL='owner@shlz.ru',
                FMONITOR_DEPLOY_STATE_DIR=tmp+'/state', FMONITOR_BACKUP_ROOT=tmp+'/backups')
    check(data, True)  # Existing installations have neither setting.
    legacy = services()
    assert legacy['jobs-scheduler']['environment'][FLAG] == 'false'
    assert not any(s.get('environment', {}).get(KEY) for s in legacy.values())
    check({**data, FLAG: 'true', KEY: SECRET}, False)  # Never switch on integrations implicitly.
    data.update(FMONITOR_JOBS_ENABLED='true', FMONITOR_BITRIX_WEBHOOK_URL='https://example.test/rest/1/fixture/',
                FMONITOR_BITRIX_DEPARTMENT_IDS_JSON='[1]', FMONITOR_ERP_HOST='erp.example.test',
                FMONITOR_ERP_DATABASE='erp', FMONITOR_ERP_USER='reader', FMONITOR_ERP_PASSWORD='fixture')
    check(data, True)
    for overrides in [{FLAG: '1'}, {FLAG: 'true'}, {KEY: SECRET}, {FLAG: 'false', KEY: SECRET},
                      {FLAG: 'true', KEY: 'z'*64}, {FLAG: 'true', KEY: SECRET+'0'}, {DIR: '/tmp'}]:
        check({**data, **overrides}, False)
    check({**data, FLAG: 'true', KEY: SECRET}, True)
    enabled = services()
    assert {name for name, service in enabled.items() if SECRET in json.dumps(service)} == {'php', 'jobs-scheduler'}
    assert enabled['jobs-scheduler']['environment'][FLAG] == 'true'
    for name in ['php', 'jobs-scheduler']:
        service = enabled[name]
        assert service['environment'][KEY] == SECRET
        assert service['environment'][DIR] == '/home/fmonitor/.local/state/otiz-display'
        assert any(v['source'] == 'state' and v['target'] == '/home/fmonitor/.local/state' for v in service['volumes'])
        assert SECRET not in json.dumps(service['command'])
    mode = 'FMONITOR_INSPECTION_WRITE_MODE'
    check({**data, mode: 'atomic'}, False)
    check({**data, FLAG: 'true', KEY: SECRET, mode: 'unknown'}, False)
    check({**data, FLAG: 'true', KEY: SECRET, mode: 'atomic'}, True)
    for hybrid, router_ip in [(False,''),(True,''),(True,'192.168.0.6')]:
        script = '''set -eu
ROOT=$PWD
source <(sed '$d' deploy/production/manage)
ENV_FILE=$1; VERB=check-config; load_config; resolve_auto_paths; resolve_build_identity; validate; export_config
HYBRID=$2; export FMONITOR_ROUTER_IPV4=$3 BLUE_IMAGE=example:blue GREEN_IMAGE=example:green ROUTER_IMAGE=example:router
dc --profile '*' config --format json
'''
        # manage resolves ROOT from its own location. Run its functions with a proper $0.
        rendered=run('bash','-c',script,str(DEPLOY/'manage'),cfg,str(hybrid).lower(),router_ip)
        assert rendered.returncode==0, rendered.stderr[:240]
        scoped=json.loads(rendered.stdout)['services']
        readers={'php','jobs-scheduler'}
        if hybrid:
            readers.add('green-php')
            for service, color in [('php','blue'),('green-php','green')]:
                assert scoped[service]['image']=='example:'+color
                assert scoped[service]['environment']['FMONITOR_READINESS_SCOPE']=='build'
            assert scoped['router']['image']=='example:router'
            if router_ip:
                assert scoped['router']['networks']['default']['ipv4_address']==router_ip
            blue,green=(scoped[s] for s in ('php','green-php'))
            for key in ('FMONITOR_OTIZ_HISTORY_CONTROL','FMONITOR_OTIZ_HISTORY_DIR','FMONITOR_OTIZ_HISTORY_SOURCE',KEY):
                assert blue['environment'][key] and blue['environment'][key]==green['environment'][key]
            assert blue['volumes']==green['volumes']
        for name, service in scoped.items():
            env=service.get('environment',{})
            mounts={v['target']:v for v in service.get('volumes',[])}
            assert ('FMONITOR_OTIZ_HISTORY_CONTROL' in env)==(name in readers)
            assert ('/run/fmonitor-history' in mounts)==(name in readers or name=='migrate')
            if name=='migrate':
                assert mounts['/run/fmonitor-history']['read_only'] and not mounts['/run/fmonitor-history']['bind']['create_host_path']
            assert ('/run/fmonitor-import-password' in mounts)==(name=='jobs-worker')
            assert '/run/fmonitor-history-admin' not in mounts
            if name in readers:
                assert env[mode]=='atomic' and env[KEY]==SECRET
                assert mounts['/run/fmonitor-history']['read_only']
                assert mounts['/run/fmonitor-history']['bind']['create_host_path'] is False
        assert scoped['prepare']['environment'][mode]=='atomic'
        assert scoped['jobs-worker']['environment'][mode]=='atomic'
    check({**data, FLAG: 'true', KEY: SECRET}, True)
    # Only an isolated mode change on the installed release may use stopped slots.
    old=Path(tmp)/'old-config'; new=Path(tmp)/'new-config'
    direct='SETTING=original\n'; atomic=direct+mode+'=atomic\n'
    for before, after, expected in [(direct,atomic,'switch'),(atomic,direct,'switch'),
        (atomic,atomic+'OTHER=yes\n','ordinary'),(direct,direct+'OTHER=yes\n','ordinary'),
        (direct,atomic+'OTHER=yes\n',None),(atomic,'SETTING=changed\n',None),
        (atomic,mode+'=direct\n'+direct,'switch'),(direct,atomic+mode+'=direct\n',None)]:
        old.write_text(before); new.write_text(after)
        result=run('bash','-c','source deploy/production/hybrid.sh; hybrid_history_change "$1" "$2"','test',old,new)
        if expected is None: assert result.returncode!=0
        else: assert result.returncode==0 and result.stdout.strip()==expected
    # An unavailable route must not block revoking a live repair login.
    route_state=Path(tmp)/'route-state'; route_state.mkdir()
    image='sha256:'+'1'*64
    (route_state/'slots').write_text(f'2 stable green {image} {image} {image} no\n')
    (route_state/'installed').write_text(f'image_id={image}\n')
    script='''set -eu
source deploy/production/hybrid.sh
regular_private(){ test -f "$1"; }
fail(){ exit 64; }
FMONITOR_DEPLOY_STATE_DIR=$1; VERB=inspection-history; HISTORY_ACTION=$2; hybrid_load
'''
    for action, expected in [('recover',0),('activate',64),('repair',64)]:
        assert run('bash','-c',script,'test',route_state,action).returncode==expected
    (route_state/'installed').write_text('image_id=wrong\n')
    assert run('bash','-c',script,'test',route_state,'recover').returncode==64
    # Production must not activate an empty, malformed or failed publication.
    script='''set -eu
source deploy/production/inspection-history-window.sh
COMPOSE_PROJECT_NAME=fm2-prod-fm
note(){ :; }
history_window_step(){
  case $1 in
    prepare) echo "$prepared";;
    publish) echo "$published"; return "$publish_exit";;
    activate) test "$2" = "$prepared"; echo activated;;
    *) exit 99;;
  esac
}
prepared=$1; published=$2; publish_exit=$3
history_window_activate
'''
    for generation, count, code, accepted in [('a'*32,'243','0',True), ('a'*32,'0','0',False),
        ('a'*32,'unexpected','0',False), ('b'*31,'243','0',False), ('a'*32,'243','1',False)]:
        result=run('bash','-c',script,'test',generation,count,code)
        assert (result.returncode==0)==accepted and ('activated' in result.stdout)==accepted
    # Use the actual parser and activation path in an isolated checkout. No real services.
    project = Path(tmp)/'checkout'
    project.mkdir()
    (project/'deploy').symlink_to(ROOT/'deploy', target_is_directory=True)
    state = Path(tmp)/'state'
    state.mkdir(mode=0o700)
    live = project/'.env'
    installed = state/'installed.env'
    (state/'installed').write_text('state=installed\n')
    script = (DEPLOY/'manage').read_text().rsplit('main "$@"', 1)[0] + '''
ROOT=$PWD
lock(){ echo locked; }
prereq(){ :; }
installed(){ cmp -s .env "$FMONITOR_DEPLOY_STATE_DIR/installed.env"; }
installed_image(){ :; }
update_locked(){
  [[ $FMONITOR_OTIZ_DISPLAY_ENABLED == true && ${#FMONITOR_OTIZ_DISPLAY_KEY} == 64 ]]
  grep -qxF "FMONITOR_OTIZ_DISPLAY_KEY=$FMONITOR_OTIZ_DISPLAY_KEY" .env
  if [[ ${SIMULATE_FAILURE:-} == before ]]; then return 75; fi
  cp .env "$FMONITOR_DEPLOY_STATE_DIR/installed.env"
  echo updated
}
main enable-otiz-display --env-file .env
'''
    def activate(source='a'*40, failure=''):
        return subprocess.run(['bash','-c',script,str(DEPLOY/'manage')],cwd=project,
                              env=dict(ENV,EXPECTED_SOURCE=source,SIMULATE_FAILURE=failure),capture_output=True,timeout=20)
    for options in [{}, {FLAG:'false',KEY:''}]:
        check({**data,**options},True)
        original = cfg.read_bytes()
        for path in (live,installed):
            path.write_bytes(original)
            path.chmod(0o600)
        assert activate('b'*40).returncode != 0 and live.read_bytes() == original
        assert activate(failure='before').returncode == 75 and live.read_bytes() == original
        result = activate()
        assert result.returncode == 0 and result.stdout.splitlines() == [b'locked',b'updated'], 'activation failed'
        changed = dict(line.split('=',1) for line in live.read_text().splitlines())
        key = changed.pop(KEY)
        assert len(bytes.fromhex(key)) == 32 and key.encode() not in result.stdout + result.stderr
        assert changed.pop(FLAG) == 'true' and changed == data
        assert live.stat().st_mode & 0o777 == 0o600
        assert any(p.read_bytes() == original and p.stat().st_mode & 0o777 == 0o600 for p in state.glob('before-otiz-display.*'))
        published = live.read_bytes()
        again = activate()
        assert again.returncode == 0 and b'ALREADY_ENABLED' in again.stdout and live.read_bytes() == published
        assert not list(project.glob('.env.otiz.*')) and not list(state.glob('otiz-candidate.*'))
    # The second opt-in shares the installed receipt and recovery path with the display.
    script = script.split('update_locked(){')[0] + '''
dc(){
  [[ $* == 'exec -T jobs-worker php bin/fmonitor2-osticket.php check-bootstrap' && ${BOOTSTRAP:-} == ready ]]
}
update_locked(){
  [[ $FMONITOR_OSTICKET_ENABLED == 1 && $FMONITOR_OSTICKET_USERNAME == operator ]]
  [[ $FMONITOR_OSTICKET_PASSWORD == "$EXPECTED_PASSWORD" ]]
  if [[ ${SIMULATE_FAILURE:-} == before ]]; then return 75; fi
  cp .env "$FMONITOR_DEPLOY_STATE_DIR/installed.env"
  echo updated
}
main enable-osticket --env-file .env
'''
    password = 'fixture$notExpanded #=value!'
    def enable_ticket(secret=password, bootstrap='ready', failure=''):
        result = subprocess.run(['bash','-c',script,str(DEPLOY/'manage')],cwd=project,
            env=dict(ENV,EXPECTED_SOURCE='a'*40,OSTICKET_LOGIN='operator',OSTICKET_SECRET=secret,
                     EXPECTED_PASSWORD=password,BOOTSTRAP=bootstrap,SIMULATE_FAILURE=failure),capture_output=True,timeout=20)
        assert password.encode() not in result.stdout + result.stderr
        return result
    for args in [{'secret':''},{'secret':'bad\nKEY=1'},{'bootstrap':'missing'},{'failure':'before'}]:
        assert enable_ticket(**args).returncode != 0 and live.read_bytes() == published
    assert enable_ticket().returncode == 0
    assert live.stat().st_mode & 0o777 == 0o600 and live.read_bytes() == installed.read_bytes()
    assert live.read_text().count('FMONITOR_OSTICKET_ENABLED=1') == 1
    assert 'FMONITOR_OSTICKET_PASSWORD="'+password+'"' in live.read_text()
    assert 'FMONITOR_OTIZ_DISPLAY_KEY='+key in live.read_text()
    assert b'OSTICKET_ALREADY_ENABLED' in enable_ticket().stdout
    assert not list(project.glob('.env.osticket.*')) and not list(state.glob('osticket-candidate.*'))
print('PASS: production OTIZ display and osTicket opt-in, recovery and secret consumers')
