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
print('PASS: production OTIZ display opt-in, legacy defaults, private shared volume and secret consumers')
